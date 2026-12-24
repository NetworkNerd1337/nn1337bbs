<?php
// Regression tests for the bug / adversarial review: every case here was a confirmed defect.
use NN\Crypto;
use NN\Totp;

[$cfg, $db, $dir] = nn_test_env();
preg_match('/password: (\S+)/', file_get_contents("$dir/INITIAL-SYSOP-PASSWORD.txt"), $m); $tmp = $m[1];
$secretOf = static function (string $handle) use ($db, $cfg): string {
    foreach ($db->all('SELECT state FROM sessions') as $r) { $x = json_decode($r['state'], true); if (isset($x['d']['sec']) && ($x['d']['handle'] ?? '') === $handle) return Crypto::open($x['d']['sec'], Crypto::key($cfg)); }
    return '';
};
$uid = static fn(string $h): int => (int)$db->val('SELECT id FROM users WHERE handle_lc=?', [strtolower($h)]);

// --- a forced password change cannot be skipped
$s = new Caller($cfg, $db, '10.3.0.1');
$s->send(); $s->seq('Sysop', $tmp);
$s->send(Totp::code($secretOf('Sysop'), intdiv(time(), 30)));
has($s->send(''), 'must choose a new password', 'temp password must be changed');
$out = $s->send(null, ['hello' => true]);
ok(!str_contains($out, 'Main Menu') && str_contains($out, 'must choose a new password'), 'a page reload (hello) does not skip the forced password change');
ok(!str_contains($s->send('M'), 'Message Menu'), 'no menu is reachable while the change is owed');
$s->send(null, ['hello' => true]);
has($s->send($tmp), 'different from the temporary one', 'the temporary password cannot be kept');
has($s->send(str_repeat('x', 73)), '10 to 72', 'passwords longer than bcrypt reads are refused');
$s->seq('a much better passphrase', 'a much better passphrase');
has($s->log, 'Welcome, Sysop', 'after the change the sysop is let in'); $s->send('');
ok((int)$db->val('SELECT must_change_pass FROM users WHERE id=1') === 0, 'flag cleared');

// --- logon throttling: a stranger cannot lock a caller out, the stranger's own address is still stopped
for ($i = 0; $i < 10; $i++) { $x = new Caller($cfg, $db, "10.66.0.$i"); $x->send(); $x->seq('Sysop', "wrong-password-$i"); }
$own = new Caller($cfg, $db, '10.3.0.1'); $own->send(); $own->send('Sysop');
has($own->send('a much better passphrase'), 'Authenticator code', 'ten bad guesses from other addresses do not lock the account');
$bad = new Caller($cfg, $db, '10.66.1.1');
for ($i = 0; $i < 3; $i++) { $bad->send(); $bad->seq('Sysop', 'wrong', 'Sysop', 'wrong', 'Sysop', 'wrong'); }
$bad->send(); $bad->send('Sysop');
has($bad->send('a much better passphrase'), 'Too many failed logons', 'the guessing address itself is throttled');
// second factor: the password is known, so the limit follows the handle
for ($i = 0; $i < 8; $i++) { $x = new Caller($cfg, $db, "10.67.0.$i"); $x->send(); $x->seq('Sysop', 'a much better passphrase', '000000'); }
$x = new Caller($cfg, $db, '10.67.1.1'); $x->send(); $x->seq('Sysop', 'a much better passphrase');
has($x->send($x->totp('Sysop')), 'Too many failed logons', 'wrong second factors are limited per handle, from any address');
$db->q('DELETE FROM login_attempts');

// --- input that used to end in a database error on MySQL
$l = new Caller($cfg, $db, '10.3.0.2'); $l->send();
has($l->send(str_repeat('A', 200)), 'Enter your handle', 'an over-long handle at logon is simply asked again');
$l->send('NEW'); $l->send('Long Mail');
has($l->send(str_repeat('a', 60) . '@' . str_repeat('b', 60) . '.' . str_repeat('c', 60) . '.example.com'), 'does not look like', 'an e-mail address longer than the column is refused');
$l->send(null, ['hello' => true]); $l->send('NEW');
foreach (['Sys0p', 'S.y.s.o.p', 'Sysop_', 'Adm1n', 'R00T'] as $h) has($l->send($h), 'reserved', "handle '$h' reads as staff and is reserved");

// --- one node per caller; credential changes end other sessions
$db->q('UPDATE users SET totp_last_step=0');
$a = new Caller($cfg, $db, '10.3.1.1'); nn_register($a, 'Acid Burn');
$a2 = new Caller($cfg, $db, '10.3.1.2'); $a2->send(); $a2->seq('Acid Burn', 'correct horse battery');
$db->q('UPDATE users SET totp_last_step=0'); $a2->send($a2->totp('Acid Burn')); $a2->send('');
has($a2->log, 'Main Menu', 'second logon succeeds');
has($a->send('M'), 'Enter your handle', 'the older session of the same caller is ended');
$a = $a2;

// --- sessions that never log on are capped per address
$n0 = (int)$db->val('SELECT COUNT(*) FROM sessions');
for ($i = 0; $i < 45; $i++) { $f = new Caller($cfg, $db, '10.3.2.2'); $out = $f->send(); }
has($out, 'All nodes are busy', 'the 41st+ anonymous session from one address is refused');
ok((int)$db->val('SELECT COUNT(*) FROM sessions') - $n0 === NN\App::MAX_ANON_PER_IP, 'and no session row is created for it');
$other = new Caller($cfg, $db, '10.3.2.3'); has($other->send(), 'Enter your handle', 'other addresses are unaffected');
$db->q('DELETE FROM sessions WHERE user_id=0');

// --- settings: re-authentication is rate limited
$a->send(null, ['hello' => true]); $a->send('Y');
for ($i = 0; $i < 8; $i++) { $out = $a->seq('P', 'not my password'); if ($a->mode() === 'pause') $a->send(''); }
has($a->log, 'Too many failed attempts', 'eight wrong passwords in Settings end the session');
ok($a->token === null, 'caller is logged off');
$db->q('DELETE FROM login_attempts');
$a = new Caller($cfg, $db, '10.3.1.2'); $a->send(); $a->seq('Acid Burn', 'correct horse battery'); $db->q('UPDATE users SET totp_last_step=0'); $a->send($a->totp('Acid Burn')); $a->send('');

// --- private mail: the recipient may delete it
$b = new Caller($cfg, $db, '10.3.1.3'); nn_register($b, 'Cereal');
$b->seq('M', 'A', '1', 'E', 'Acid Burn', 'psst', 'secret words', '/S', '');
$a->send(null, ['hello' => true]); $out = $a->seq('M', 'P');
has($out, 'secret words', 'recipient reads the mail'); has($out, 'elete', 'and is offered Delete');
$a->send('D');
ok((int)$db->val("SELECT COUNT(*) FROM messages WHERE subject='psst'") === 0, 'recipient deleted their mail');

// --- uploads: recorded at once, and a caller cannot queue an unlimited number
$a->send(null, ['hello' => true]); $a->send('F');
$put = static function (Caller $c, string $name) use ($dir): string { $t = "$dir/tmp/up-" . bin2hex(random_bytes(4)); file_put_contents($t, 'data'); $c->send('U'); return $c->send('', ['upload' => ['name' => $name, 'tmp' => $t, 'size' => 4]]); };
$put($a, 'one.txt');
$a->send(null, ['hello' => true]);                                             // walk away from the description prompt
ok((int)$db->val("SELECT COUNT(*) FROM files WHERE filename='one.txt'") === 1 && count(glob("$dir/files/*")) === 1, 'an upload is tracked even if the caller never describes it');
$a->send('F');
for ($i = 0; $i < 9; $i++) { $put($a, "f$i.txt"); $a->seq('d', ''); }
$out = $a->send('U');
has($out, 'uploads waiting for the sysop', 'the 11th pending upload is refused');
ok(count(glob("$dir/files/*")) === 10, 'nothing more is stored');

// --- door engine limits
$mk = static function (array $files) use ($dir): string {
    $zip = new ZipArchive(); $path = "$dir/tmp/" . bin2hex(random_bytes(4)) . '.zip'; $zip->open($path, ZipArchive::CREATE);
    foreach ($files as $name => $body) $zip->addFromString($name, $body);
    $zip->close(); return $path;
};
$man = static fn(string $id, string $name = '') => "---\nname: " . ($name ?: "Door $id") . "\nid: $id\nversion: 0.1\nauthor: me\ndescription: test door\n---\n";
$upload = static function (Caller $c, string $zip): string { $c->send(null, ['hello' => true]); $c->seq('D', 'U'); return $c->send('', ['upload' => ['name' => 'door.zip', 'tmp' => $zip, 'size' => filesize($zip)]]); };
$run = static function (Caller $c, string $name): string {
    $c->send(null, ['hello' => true]); $out = $c->send('D');
    preg_match('/\[\s*(\d+)\]\s+' . preg_quote($name, '/') . '/', $out, $m);
    return $c->send($m[1] ?? '99');
};
$scene = static fn(string $body) => "# start\n$body\n@pause\n@exit\n";

$out = $upload($a, $mk(['door.md' => $man('deep'), 'scenes/a.md' => $scene('{' . str_repeat('abs(', 400) . '1' . str_repeat(')', 400) . '}')]));
has($out, 'too long or too deeply nested', 'a deeply nested expression is refused instead of installing a broken door');
$out = $upload($a, $mk(['door.md' => $man('chain'), 'scenes/a.md' => $scene('@set t.s = ' . implode(' + ', array_fill(0, 600, '"x"')))]));
has($out, 'too long or too deeply nested', 'so is a very long operator chain');
ok((int)$db->val("SELECT COUNT(*) FROM doors WHERE slug IN ('deep','chain')") === 0, 'neither was installed');
$out = $upload($a, $mk(['door.md' => $man('fine'), 'scenes/a.md' => $scene('@set t.s = ' . implode(' + ', array_fill(0, 150, '"x"')) . "\nlen {len(t.s)}")]));
has($out, 'passed validation', 'an ordinary long expression still compiles');
has($run($a, 'Door fine'), 'len 150', 'and runs');

$out = $upload($a, $mk(['door.md' => $man('cone'), 'scenes/a.md' => $scene("hello \u{9d}0;title\u{9c} \u{9b}31m")]));
has($out, 'control/escape', 'C1 control characters in scene text are refused');

$upload($a, $mk(['door.md' => $man('flood'), 'scenes/a.md' => $scene("@set t.i = 0\n@while t.i < 5000\n@news \"spam \" + t.i\n@set t.i += 1\n@end")]));
$run($a, 'Door flood');
ok((int)$db->val('SELECT COUNT(*) FROM door_news') === 5, 'a door can post at most five news lines per turn');

$upload($a, $mk(['door.md' => $man('hog'), 'scenes/a.md' => $scene("@set t.i = 0\n@while t.i < 300\n@set t.i += 1\n@end\n@set big = repeat(\"abcdefghijklmnopqrst\", 80)\n@set t.n = 0\n@while t.n < 7\n@set big = big + big\n@set t.n += 1\n@end\n"
    . implode("\n", array_map(static fn($i) => "@set v$i = big", range(1, 80))))]));
has($run($a, 'Door hog'), 'more data than it is allowed', 'a door cannot save an oversized state');
ok(strlen((string)$db->val('SELECT data FROM door_state WHERE door_id=(SELECT id FROM doors WHERE slug=?)', ['hog'])) < 140000, 'and nothing oversized reached the database');

$big = implode(' + ', array_fill(0, 150, 'upper(repeat("abcdefghijklmnopqrst", 80))'));
$upload($a, $mk(['door.md' => $man('slow'), 'scenes/a.md' => $scene("@set t.i = 0\n@while t.i < 19000\n" . str_repeat("@set t.s = $big\n", 12) . "@set t.i += 1\n@end")]));
$t = microtime(true); $out = $run($a, 'Door slow'); $took = microtime(true) - $t;
has($out, 'took too long', 'a door that burns CPU is stopped by the clock');
ok($took < 8, 'within a few seconds (took ' . round($took, 1) . 's)');

// a multi-byte door name must not corrupt the "doing" column
$upload($a, $mk(['door.md' => $man('uni', str_repeat('ドア', 20)), 'scenes/a.md' => $scene('hi')]));
has($run($a, mb_substr(str_repeat('ドア', 20), 0, 10)), 'hi', 'a door with a long multi-byte name runs');
has($a->send(''), 'Returning to', 'and its turn is saved without error');

// --- address-based limits work on the network an IPv6 caller controls, not on one address
ok(NN\App::netKey('203.0.113.9') === '203.0.113.9', 'IPv4 addresses are used as they are');
ok(NN\App::netKey('2001:db8:1:2:aaaa:bbbb:cccc:dddd') === '2001:db8:1:2::/64', 'IPv6 addresses are reduced to their /64');
ok(NN\App::netKey('2001:db8:1:2::1') === NN\App::netKey('2001:db8:1:2:ffff:ffff:ffff:ffff'), 'two addresses in one /64 share a key');
ok(NN\App::netKey('2001:db8:1:3::1') !== NN\App::netKey('2001:db8:1:2::1'), 'a different /64 does not');
ok(NN\App::netKey('::ffff:203.0.113.9') === '203.0.113.9', 'IPv4-mapped addresses count as IPv4');
ok(NN\App::netKey('not an address:') === 'not an address:', 'anything unparseable is kept as it is');
$db->q('DELETE FROM sessions WHERE user_id=0');
for ($i = 1; $i <= NN\App::MAX_ANON_PER_IP; $i++) (new Caller($cfg, $db, "2001:db8:9:9::$i"))->send();
has((new Caller($cfg, $db, '2001:db8:9:9:1234::1'))->send(), 'All nodes are busy for your address', 'anonymous sessions are capped per IPv6 /64');
ok(!str_contains((new Caller($cfg, $db, '2001:db8:9:a::1'))->send(), 'All nodes are busy'), 'a neighbouring /64 is unaffected');
$db->q('DELETE FROM sessions WHERE user_id=0');

// --- setup runs once even when several first requests arrive together
$sdir = sys_get_temp_dir() . '/nn-setup-' . bin2hex(random_bytes(4)); mkdir($sdir, 0700);
$sdb = "$sdir/t.sqlite";
$worker = "$sdir/w.php";
file_put_contents($worker, '<?php require ' . var_export(dirname(__DIR__) . '/app/bootstrap.php', true) . '; $cfg = ["db" => ["dsn" => "sqlite:" . $argv[1]], "storage" => $argv[2], "sysop" => "Sysop", "name" => "T", "url" => ""]; '
    . '$db = new NN\Db($cfg["db"]); $db->pdo->exec("PRAGMA busy_timeout=20000"); try { NN\Setup::ensure($cfg, $db); echo "ok"; } catch (Throwable $e) { echo "ERR " . $e->getMessage(); }');
$procs = [];
for ($i = 0; $i < 6; $i++) $procs[] = proc_open([PHP_BINARY, $worker, $sdb, "$sdir/st"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
$outs = []; foreach ($procs as $i => $p) { $outs[] = stream_get_contents($pipes[$i][1]); proc_close($p); }
ok($outs === array_fill(0, 6, 'ok'), 'six simultaneous first requests all succeed: ' . implode(',', array_unique($outs)));
$chk = new NN\Db(['dsn' => "sqlite:$sdb"]);
ok((int)$chk->val('SELECT COUNT(*) FROM users') === 1 && (int)$chk->val('SELECT COUNT(*) FROM doors') === 2 && (int)$chk->val('SELECT COUNT(*) FROM conferences') === 6, 'and setup ran exactly once');
NN\Door\Package::rm($sdir);
