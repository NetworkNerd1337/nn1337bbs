<?php
[$cfg, $db, $dir] = nn_test_env();
$db->q('UPDATE users SET totp_enabled=1, must_change_pass=0 WHERE id=1');   // tests below use ordinary callers
$a = new Caller($cfg, $db, '10.1.0.1'); nn_register($a, 'Acid Burn');
$b = new Caller($cfg, $db, '10.1.0.2'); nn_register($b, 'Cereal');

// --- messages
has($a->send('M'), 'General Chatter', 'message menu opens on the first public conference');
$a->seq('E', '', 'Hello world', 'First line', 'has a |04pipe and an ' . "\x1b[31mescape", '/S');
has($a->log, 'Message saved', 'public message saved');
$a->send('');
$b->send('M'); $out = $b->seq('N');
has($out, 'Hello world', 'other caller reads the new message');
ok(!str_contains($b->last['out'], "\x1b[31mescape") && !str_contains($b->last['out'], "\x1b[22;31mpipe"), 'user text cannot inject ANSI or pipe colours');
$b->seq('R', 'Right back at you', '/S');
has($b->log, 'Replying to Acid Burn', 'reply addresses the author');
$b->send('Q');
// private mail is private
$b->seq('A', '1', 'E', 'Acid Burn', 'psst', 'secret words', '/S', '');
$c = new Caller($cfg, $db, '10.1.0.3'); nn_register($c, 'Lord Nikon');
$c->seq('M', 'A', '1'); $out = $c->seq('R');
has($out, 'No messages here yet', 'third party cannot see private mail');
$a->seq('Q'); $a->send('M'); $out = $a->send('P');
has($out, 'secret words', 'recipient reads private mail');
$a->send('Q'); $a->send('Q');
// comment to sysop
$a->seq('C', 'Nice board', 'Love it', '/S', '');
ok($db->val("SELECT COUNT(*) FROM messages WHERE to_id=1 AND subject='Nice board'") == 1, 'comment to sysop is private mail to the sysop');
ok((int)$db->val('SELECT min_level FROM conferences WHERE name=?', ['Sysop Only']) === 255, 'sysop conference is level 255');
$c->seq('Q', 'M', 'A'); ok(!str_contains($c->last['out'], 'Sysop Only'), 'sysop conference hidden from callers');
$c->seq('6'); $c->send('Q');

// --- lists
has($a->send('U'), 'Lord Nikon', 'userlog lists callers'); $a->send('');
has($a->send('W'), 'Cereal', "who's online"); $a->send('');
has($a->send('L'), 'Acid Burn', 'last callers'); $a->send('');
has($a->send('B'), 'About this BBS', 'bulletin menu'); has($a->send('3'), 'nn1337.py', 'bulletin text'); $a->seq('', '');
has($a->send('N'), 'The board is up', 'news'); $a->send('');
$a->seq('O', 'Y', 'hack the planet'); has($a->log, 'hack the planet', 'one-liner posted'); $a->send('N');
has($a->send('X'), 'Expert mode ON', 'expert toggle'); $a->send('X');

// --- files: upload waits for approval, download is gated
$tmp = "$dir/tmp/up1"; file_put_contents($tmp, str_repeat('x', 100));
$a->seq('F', 'U'); ok($a->mode() === 'upload', 'upload prompt');
$a->send('', ['upload' => ['name' => '../../evil name.txt', 'tmp' => $tmp, 'size' => 100]]);
has($a->log, 'Received', 'upload received'); $a->seq('a text file', '');
$f = $db->one('SELECT * FROM files');
ok($f && $f['filename'] === 'evil_name.txt' && (int)$f['approved'] === 0 && is_file("$dir/files/{$f['stored']}"), 'upload sanitised, stored under a random name, unapproved');
$b->seq('Q', 'F', 'L'); ok(!str_contains($b->last['out'], 'evil_name'), 'unapproved upload is not listed'); $b->send('');
$b->seq('D', (string)$f['id']); has($b->log, 'No such file', 'unapproved upload cannot be downloaded'); $b->send('');
$big = "$dir/tmp/up2"; file_put_contents($big, str_repeat('x', 70000));
$b->send('U'); $b->send('', ['upload' => ['name' => 'big.bin', 'tmp' => $big, 'size' => 70000]]);
has($b->log, 'rejected', 'oversize upload rejected'); $b->send('');

// --- sysop
$s = new Caller($cfg, $db, '10.1.0.9'); $s->send();
$db->update('users', ['pass_hash' => password_hash('sysop password here', PASSWORD_DEFAULT), 'totp_secret' => NN\Crypto::seal($sec = NN\Totp::newSecret(), NN\Crypto::key($cfg))], 'id=1');
$s->seq('Sysop', 'sysop password here', NN\Totp::code($sec, intdiv(time(), 30)), '');
has($s->send('S'), 'Uploads waiting: 1', 'sysop menu shows pending uploads');
$s->seq('F', (string)$f['id']); $s->send('');
ok((int)$db->val('SELECT approved FROM files WHERE id=?', [(int)$f['id']]) === 1, 'sysop approves the upload');
$b->seq('D', (string)$f['id']); ok(($b->last['download']['url'] ?? '') === 'api.php?dl=' . $f['id'], 'approved file can be downloaded'); $b->send('');
$s->seq('N', 'Big news', 'something |14happened', '/S', ''); ok($db->val("SELECT COUNT(*) FROM news WHERE title='Big news'") == 1, 'sysop posts news');
$s->seq('U', 'Cereal', 'R'); preg_match('/must be changed at next logon\): (\S+)/', $s->log, $m); $s->send('');
ok(!empty($m[1]) && (int)$db->val("SELECT must_change_pass FROM users WHERE handle_lc='cereal'") === 1, 'sysop resets a password to a one-time temporary one');
$s->seq('U', 'Cereal', 'K', ''); has($b->send('Q'), 'Enter your handle', 'locking a user disconnects them');
$b->seq('Cereal', $m[1] ?? ''); has($b->log, 'Invalid handle or password', 'locked user cannot log on');
$s->seq('U', 'Sysop', 'K'); has($s->log, 'cannot lock yourself', 'sysop cannot lock themselves out'); $s->send('');
$s->seq('C', 'Test Conf', 'desc', ''); ok($db->val("SELECT COUNT(*) FROM conferences WHERE name='Test Conf'") == 1, 'sysop adds a conference');

// --- settings: sensitive changes need password + fresh code
$a->seq('Q', 'Y'); has($a->log, 'Two-factor: enabled', 'settings screen');
$a->seq('P', 'wrong password'); has($a->log, 'Wrong password', 'password change needs the current password'); $a->send('');
$db->q("UPDATE users SET totp_last_step=0 WHERE handle_lc='acid burn'");
$a->seq('B', 'correct horse battery', $a->totp('Acid Burn')); has($a->log, 'New backup codes', 'backup codes regenerated after password + code');
// time limit
$st = json_decode($db->one('SELECT state FROM sessions WHERE user_id=?', [(int)$db->val("SELECT id FROM users WHERE handle_lc='acid burn'")])['state'], true);
$st['login_at'] = time() - 91 * 60; $db->q('UPDATE sessions SET state=? WHERE user_id=?', [json_encode($st), (int)$db->val("SELECT id FROM users WHERE handle_lc='acid burn'")]);
has($a->send(''), 'time for this call has expired', 'per-call time limit is enforced');
