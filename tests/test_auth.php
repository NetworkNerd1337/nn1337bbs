<?php
[$cfg, $db, $dir] = nn_test_env();

// --- default sysop: temp password -> forced MFA enrolment -> forced password change
$pwFile = file_get_contents("$dir/INITIAL-SYSOP-PASSWORD.txt");
preg_match('/password: (\S+)/', $pwFile, $m); $tmp = $m[1];
$s = new Caller($cfg, $db);
has($s->send(), 'Enter your handle', 'welcome screen asks for a handle');
$s->send('Sysop');
ok($s->mode() === 'pass', 'password prompt is masked');
$out = $s->send($tmp);
has($out, 'Two-Factor Authentication Setup', 'sysop without MFA is forced to enrol');
has($out, '▀', 'QR code is drawn');
$st = json_decode($db->one('SELECT state FROM sessions')['state'], true);
$secret = NN\Crypto::open($st['d']['sec'], NN\Crypto::key($cfg));
ok(!str_contains($db->one('SELECT state FROM sessions')['state'], $secret), 'TOTP secret is not stored in clear in the session');
has($s->send('000000'), 'not right', 'wrong enrolment code rejected');
$out = $s->send(NN\Totp::code($secret, intdiv(time(), 30)));
has($out, 'Backup Codes', 'backup codes shown after enrolment');
preg_match_all('/[A-Z2-9]{4}-[A-Z2-9]{4}/', $out, $codes); ok(count($codes[0]) === 10, 'ten backup codes');
has($s->send(''), 'must choose a new password', 'temp password must be changed');
has($s->send('short'), 'at least 10', 'weak password refused');
$s->seq('a much better passphrase', 'a much better passphrase');
has($s->log, 'Welcome, Sysop', 'sysop reaches the logon banner');
has($s->send(''), 'Main Menu', 'main menu');
has($s->log, 'Sysop Menu', 'sysop sees the sysop menu entry');
ok((int)$db->val('SELECT must_change_pass FROM users WHERE id=1') === 0, 'must_change_pass cleared');
$s->seq('G', 'Y'); has($s->log, 'NO CARRIER', 'goodbye');
ok($db->val('SELECT COUNT(*) FROM sessions') == 0, 'session deleted at logoff');

// --- normal logon: password + TOTP, replay protection, backup code, lockout
$s = new Caller($cfg, $db);
$s->send(); $s->send('sysop');
has($s->send('a much better passphrase'), 'Authenticator code', 'password alone is not enough');
$code = $s->totp('Sysop');
has($s->send($code), 'Invalid authentication code', 'a TOTP code cannot be replayed (already used at enrolment/this step)');
$s->seq('Sysop', 'a much better passphrase');
$s->send($codes[0][0]);
has($s->log, 'Backup code accepted', 'backup code works');
$s2 = new Caller($cfg, $db, '10.0.0.2');
$s2->send(); $s2->seq('Sysop', 'a much better passphrase'); $s2->send($codes[0][0]);
has($s2->log, 'Invalid authentication code', 'backup code works only once');

$bad = new Caller($cfg, $db, '10.9.9.9');
for ($i = 0; $i < 4; $i++) { $bad->send(); $bad->seq('Sysop', 'wrong', 'Sysop', 'wrong', 'Sysop', 'wrong'); }
$bad->send(); $bad->send('Sysop');
has($bad->send('a much better passphrase'), 'Too many failed logons', 'brute force is throttled');
$db->q('DELETE FROM login_attempts');
$nobody = new Caller($cfg, $db); $nobody->send(); $nobody->send('NoSuchUser');
has($nobody->send('whatever whatever'), 'Invalid handle or password', 'unknown handle gets the same error as a bad password');

// --- registration
$u = new Caller($cfg, $db, '10.0.0.3');
nn_register($u, 'Zero Cool');
has($u->log, 'Main Menu', 'new caller reaches the main menu');
ok(!str_contains($u->log, 'Sysop Menu'), 'ordinary caller has no sysop menu');
$row = $db->one("SELECT * FROM users WHERE handle_lc='zero cool'");
ok($row && (int)$row['totp_enabled'] === 1 && (int)$row['level'] === 10, 'user row created with MFA on, level 10');
ok(password_verify('correct horse battery', $row['pass_hash']) && !str_contains($row['totp_secret'], 'otpauth'), 'password hashed, secret sealed');
$u->send('S'); ok(!str_contains($u->last['out'], 'Sysop Command'), 'S does nothing for a normal caller');
$dup = new Caller($cfg, $db); $dup->send(); $dup->send('NEW');
has($dup->send('zero cool'), 'already taken', 'duplicate handle refused (case-insensitive)');
has($dup->send('sysop'), 'reserved', 'sysop handle cannot be re-registered');
has($dup->send('x|04y'), 'Handles are', 'handles cannot carry colour codes');

// --- session token hygiene
$t1 = $u->token;
$fresh = new Caller($cfg, $db); $fresh->send(); $pre = $fresh->token;
$fresh->seq('Zero Cool', 'correct horse battery'); 
sleep(0); $db->q('UPDATE users SET totp_last_step=0 WHERE handle_lc=?', ['zero cool']);
$fresh->send($fresh->totp('Zero Cool'));
ok($fresh->token !== $pre, 'session token is rotated at logon');
$ghost = new Caller($cfg, $db); $ghost->token = $pre;
has($ghost->send('S'), 'Enter your handle', 'the pre-logon token is dead after rotation');
$db->q('UPDATE sessions SET last_active=last_active-2000');
has($u->send('M'), 'Enter your handle', 'idle sessions expire');
