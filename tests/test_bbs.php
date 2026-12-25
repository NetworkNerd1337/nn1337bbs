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
// the sysop lists users and deletes an approved file
$o = $s->send('L');
ok(str_contains($o, 'Sysop') && str_contains($o, 'Cereal') && str_contains($o, 'registered user(s)'), 'sysop lists the registered handles');
$w = 0; foreach (preg_split('/\r?\n/', preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $o)) as $l) $w = max($w, mb_strlen($l)); ok($w <= 79, "the user list fits the screen ($w)");
$s->send('');
$path = $dir . '/files/' . $db->val('SELECT stored FROM files WHERE id=?', [(int)$f['id']]);
ok(is_file($path), 'the approved file is on disk');
has($s->send('X'), $f['filename'], 'the delete list shows approved files too'); has($s->last['out'], 'live', 'and their state');
has($s->send('99999'), 'No file has that number', 'a wrong number is refused');
has($s->send((string)$f['id']), 'for good?', 'deleting asks first');
has($s->send('N'), 'Nothing was deleted', 'N keeps the file'); ok(is_file($path) && $db->val('SELECT COUNT(*) FROM files WHERE id=?', [(int)$f['id']]) == 1, 'on disk and in the list');
$s->send((string)$f['id']); has($s->send('Y'), 'Deleted ' . $f['filename'], 'Y deletes it');
ok(!is_file($path) && $db->val('SELECT COUNT(*) FROM files WHERE id=?', [(int)$f['id']]) == 0, 'from disk and from the list');
$s->send('');
$c2 = new Caller($cfg, $db, '10.1.0.77'); nn_register($c2, 'Nosey'); $c2->send(null, ['hello' => true]); $c2->send('S');
$sid = $db->val("SELECT s.id FROM sessions s JOIN users u ON u.id=s.user_id WHERE u.handle_lc='nosey'");
$st = json_decode((string)$db->val('SELECT state FROM sessions WHERE id=?', [$sid]), true); $st['mod'] = 'Sysop'; $st['step'] = 'fdel';
$db->update('sessions', ['state' => json_encode($st)], 'id=?', [$sid]);
ok(!str_contains($c2->send('1'), 'for good?'), 'a caller whose session is pointed at the sysop screen gets nowhere');
$s->seq('N', 'Big news', 'something |14happened', '/S', ''); ok($db->val("SELECT COUNT(*) FROM news WHERE title='Big news'") == 1, 'sysop posts news');
$o = preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $s->seq('U', 'Cereal', 'R')); preg_match('/^\s+([a-z2-9]{4}(?:-[a-z2-9]{4}){3})\s*$/m', $o, $m); $s->send('');
ok(!empty($m[1]) && (int)$db->val("SELECT must_change_pass FROM users WHERE handle_lc='cereal'") === 1, 'sysop resets a password to a one-time temporary one');
$w = 0; foreach (preg_split('/\r?\n/', $o) as $l) $w = max($w, mb_strlen($l)); ok($w <= 79, "the temporary password is not wrapped by the screen edge ($w)");
ok(password_verify($m[1] ?? '', (string)$db->val("SELECT pass_hash FROM users WHERE handle_lc='cereal'")), 'and what is shown is what was stored');
$t = new Caller($cfg, $db, '10.1.0.33'); $t->send(); $t->seq('Cereal', $m[1] ?? '');
has($t->last['out'], 'Authenticator code', 'the temporary password as shown is accepted at logon');
$s->seq('U', 'Cereal', 'K', ''); has($b->send('Q'), 'Enter your handle', 'locking a user disconnects them');
$b->seq('Cereal', $m[1] ?? ''); has($b->log, 'Invalid handle or password', 'locked user cannot log on');
$s->seq('U', 'Sysop', 'K'); has($s->log, 'cannot lock yourself', 'sysop cannot lock themselves out'); $s->send('');
$s->seq('C', 'A', 'Test Conf', 'desc', '', ''); ok($db->val("SELECT COUNT(*) FROM conferences WHERE name='Test Conf'") == 1, 'sysop adds a conference');

// --- settings: sensitive changes need password + fresh code
$a->seq('Q', 'Y'); has($a->log, 'Two-factor: enabled', 'settings screen');
$a->seq('P', 'wrong password'); has($a->log, 'Wrong password', 'password change needs the current password'); $a->send('');
$db->q("UPDATE users SET totp_last_step=0 WHERE handle_lc='acid burn'");
$a->seq('B', 'correct horse battery', $a->totp('Acid Burn')); has($a->log, 'New backup codes', 'backup codes regenerated after password + code');
// time limit
$st = json_decode($db->one('SELECT state FROM sessions WHERE user_id=?', [(int)$db->val("SELECT id FROM users WHERE handle_lc='acid burn'")])['state'], true);
$st['login_at'] = time() - 91 * 60; $db->q('UPDATE sessions SET state=? WHERE user_id=?', [json_encode($st), (int)$db->val("SELECT id FROM users WHERE handle_lc='acid burn'")]);
has($a->send(''), 'time for today has expired', 'the time limit is enforced');
$uidA = (int)$db->val("SELECT id FROM users WHERE handle_lc='acid burn'");
ok((int)$db->val('SELECT time_used FROM users WHERE id=?', [$uidA]) >= 90 * 60, 'time used is recorded against the caller');
// ...and it is a daily allowance: logging on again does not refill it
$db->q("UPDATE users SET totp_last_step=0 WHERE id=?", [$uidA]);
$a->send(''); $out = $a->seq('Acid Burn', 'correct horse battery', $a->totp('Acid Burn'));
has($out, 'used all 90 minutes of your time for today', 'logging on again the same day does not refill the clock');
ok($a->token === null, 'and the caller is logged off');
// half used: the next call starts with what is left
$db->q('UPDATE users SET time_used=?, totp_last_step=0 WHERE id=?', [45 * 60, $uidA]);
$a->send(''); $a->seq('Acid Burn', 'correct horse battery', $a->totp('Acid Burn'));
has($a->send(null, ['hello' => true]), 'Time Left: 45', 'a later call the same day starts with the minutes that remain');
// a new UTC day gives a full allowance, even in the middle of a call
$db->q('UPDATE users SET time_day=time_day-1, time_used=? WHERE id=?', [89 * 60, $uidA]);
$st = json_decode($db->one('SELECT state FROM sessions WHERE user_id=?', [$uidA])['state'], true);
$st['time_day']--; $st['used0'] = 89 * 60; $db->q('UPDATE sessions SET state=? WHERE user_id=?', [json_encode($st), $uidA]);
has($a->send(null, ['hello' => true]), 'Time Left: 90', 'the clock resets when a new day begins');
// the sysop has no limit

// --- posting limits
$db->q("DELETE FROM login_attempts WHERE akey LIKE 'w:%'");
for ($i = 0; $i < NN\Screens\OneLiners::MAX_PER_HOUR; $i++) $db->insert('login_attempts', ['akey' => "w:ol:$uidA", 'at' => time()]);
$a->send(null, ['hello' => true]); $n0 = (int)$db->val('SELECT COUNT(*) FROM oneliners');
has($a->seq('O', 'Y', 'one too many'), 'one-liners an hour', 'one-liners are rate limited'); $a->send('');
ok((int)$db->val('SELECT COUNT(*) FROM oneliners') === $n0, 'and the extra one is not stored');
$db->q('UPDATE login_attempts SET at=at-3700 WHERE akey=?', ["w:ol:$uidA"]);
$a->send(null, ['hello' => true]); $a->seq('O', 'Y', 'an hour later'); ok((int)$db->val('SELECT COUNT(*) FROM oneliners') === $n0 + 1, 'the limit lifts after an hour'); $a->send('N');
$m0 = (int)$db->val('SELECT COUNT(*) FROM messages');
$a->send(null, ['hello' => true]); $a->seq('M', 'A', '2', 'E', '', 'Counted', 'body', '/S');
ok((int)$db->val('SELECT COUNT(*) FROM messages') === $m0 + 1 && (int)$db->val('SELECT COUNT(*) FROM login_attempts WHERE akey=?', ["w:msg:$uidA"]) === 1, 'a saved message counts towards the hourly limit');
for ($i = 1; $i < NN\Screens\Messages::MAX_POSTS_PER_HOUR; $i++) $db->insert('login_attempts', ['akey' => "w:msg:$uidA", 'at' => time()]);
$a->send(null, ['hello' => true]); has($a->seq('M', 'A', '2', 'E'), 'messages in the last hour', 'posting is rate limited before the editor opens'); $a->send('');
ok((int)$db->val('SELECT COUNT(*) FROM messages') === $m0 + 1, 'and nothing more is stored');
// a caller already in the editor when the limit is reached does not get the message saved either
$db->q('DELETE FROM login_attempts WHERE akey=?', ["w:msg:$uidA"]);
$a->send(null, ['hello' => true]); $a->seq('M', 'A', '2', 'E', '', 'Raced', 'body');
for ($i = 0; $i < NN\Screens\Messages::MAX_POSTS_PER_HOUR; $i++) $db->insert('login_attempts', ['akey' => "w:msg:$uidA", 'at' => time()]);
has($a->send('/S'), 'was not saved', 'the limit is checked again when the message is saved');
ok((int)$db->val('SELECT COUNT(*) FROM messages') === $m0 + 1, 'so it cannot be bypassed from inside the editor');
$db->q("DELETE FROM login_attempts WHERE akey LIKE 'w:%'");

// --- paging the sysop
$db->q("DELETE FROM login_attempts WHERE akey LIKE 'w:%'"); $db->q('DELETE FROM sessions WHERE user_id=1');
$a->send(null, ['hello' => true]);
has($a->send('P'), 'not at the console', 'paging with no sysop online offers a comment instead'); $a->send('N');
$s2 = new Caller($cfg, $db, '10.1.0.9'); $s2->send(); $s2->seq('Sysop', 'sysop password here');
$db->update('users', ['totp_last_step' => 0], 'id=1'); $s2->send(NN\Totp::code($sec, intdiv(time(), 30)));
$s2->send(null, ['hello' => true]);
has($a->send('P'), 'Sysop is online on node', 'with the sysop online, paging says so');
has($a->send('door |12broke'), 'left on the sysop', 'and leaves the page'); $a->send('');
ok((int)$db->val('SELECT COUNT(*) FROM pages WHERE seen=0') === 1, 'one page is waiting');
$o = preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $s2->send('W')); $o .= preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $s2->send(''));
ok(str_contains($o, 'PAGE: Acid Burn on node') && str_contains($o, '"door |12broke"'), 'the sysop sees the page and its reason at the next menu, colour codes shown as plain text');
ok((int)$db->val('SELECT COUNT(*) FROM pages WHERE seen=0') === 0, 'and it is shown once');
ok(!str_contains($s2->send('W') . $s2->send(''), 'PAGE:'), 'not again');
has($s2->send('P'), 'You are the sysop', 'the sysop cannot page themselves'); $s2->send('');
$a->seq('P', 'two', ''); $a->seq('P', 'three', '');
has($a->send('P'), 'several times already', 'pages are limited per caller'); $a->send('');

// --- the user editor changes every attribute
$plainOut = static fn(string $o): string => preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $o);
$s2->send(null, ['hello' => true]); $s2->send('S');
$o = $plainOut($s2->seq('U', 'Acid Burn'));
ok(str_contains($o, 'E-mail: acidburn@example.com') && str_contains($o, 'From:   Testville, TS') && str_contains($o, 'Joined:'), 'the user editor shows e-mail, location and dates');
$w = 0; foreach (preg_split('/\r?\n/', $o) as $l) $w = max($w, mb_strlen($l)); ok($w <= 79, "and fits the screen ($w)");
has($s2->seq('E', 'not-an-address'), 'does not look like', 'a bad e-mail is refused');
has($s2->seq('E', 'burn@example.org'), 'E-mail changed', 'e-mail can be changed'); ok($db->val("SELECT email FROM users WHERE handle_lc='acid burn'") === 'burn@example.org', 'and is stored');
has($s2->seq('F', 'New York, NY'), 'Location changed', 'location can be changed'); ok($db->val("SELECT location FROM users WHERE handle_lc='acid burn'") === 'New York, NY', 'and is stored');
has($s2->seq('F', ''), 'Not changed', 'ENTER keeps the old value');
has($s2->seq('H', 'Cereal'), 'already has that handle', 'a handle in use is refused');
has($s2->seq('H', 'x'), '2-20 characters', 'a malformed handle is refused');
$aid = (int)$db->val("SELECT id FROM users WHERE handle_lc='acid burn'"); $posts = (int)$db->val('SELECT COUNT(*) FROM messages WHERE from_id=?', [$aid]);
has($s2->seq('H', 'Kate Libby'), 'Handle changed', 'a handle can be changed');
ok((int)$db->val("SELECT id FROM users WHERE handle_lc='kate libby'") === $aid && !$db->val("SELECT 1 FROM users WHERE handle_lc='acid burn'"), 'the account answers to the new handle only');
ok($posts > 0 && (int)$db->val("SELECT COUNT(*) FROM messages WHERE from_id=? AND from_name='Kate Libby'", [$aid]) === $posts, 'and the name on their messages follows');
$s2->send('Q');

// --- conferences and file areas can be edited and deleted
$s2->send(null, ['hello' => true]); $s2->send('S');
$cid = (int)$db->val("SELECT id FROM conferences WHERE name='Test Conf'");
$o = $plainOut($s2->send('C')); ok(str_contains($o, 'Test Conf') && str_contains($o, '(private mail)'), 'the conference manager lists every conference');
$w = 0; foreach (preg_split('/\r?\n/', $o) as $l) $w = max($w, mb_strlen($l)); ok($w <= 79, "and fits the screen ($w)");
$s2->seq("E $cid", 'Renamed Conf', '', '50');
ok($db->one('SELECT name, descr, min_level FROM conferences WHERE id=?', [$cid]) == ['name' => 'Renamed Conf', 'descr' => 'desc', 'min_level' => 50], 'editing changes the name and level and keeps what was skipped');
$mailId = (int)$db->val('SELECT id FROM conferences WHERE is_mail=1');
has($s2->send("D $mailId"), 'cannot be deleted', 'the private mail conference cannot be deleted');
$db->insert('messages', ['conf_id' => $cid, 'from_id' => 1, 'from_name' => 'Sysop', 'subject' => 'x', 'body' => 'y', 'created_at' => time()]);
has($s2->send("D $cid"), 'and the 1 message(s)', 'deleting a conference says how much goes with it');
has($s2->send('N'), 'Nothing was deleted', 'N keeps it'); $s2->send("D $cid"); has($s2->send('Y'), 'Deleted Renamed Conf', 'Y deletes it');
ok(!$db->val('SELECT 1 FROM conferences WHERE id=?', [$cid]) && !$db->val('SELECT 1 FROM messages WHERE conf_id=?', [$cid]), 'with its messages');
$s2->send('');
$s2->seq('A', 'A', 'Scratch Area', 'tmp', '');
$arId = (int)$db->val("SELECT id FROM file_areas WHERE name='Scratch Area'"); ok($arId > 0, 'a file area is added from the manager');
file_put_contents($dir . '/files/doomed.bin', 'x'); $db->insert('files', ['area_id' => $arId, 'filename' => 'doomed.txt', 'stored' => 'doomed.bin', 'size' => 1, 'uploader_id' => 1, 'uploader' => 'Sysop', 'created_at' => time(), 'approved' => 1]);
$s2->seq("E $arId", '', '-', ''); ok($db->val('SELECT descr FROM file_areas WHERE id=?', [$arId]) === '', 'a description can be cleared');
$s2->send("D $arId"); $s2->send('Y');
ok(!$db->val('SELECT 1 FROM file_areas WHERE id=?', [$arId]) && !is_file($dir . '/files/doomed.bin'), 'deleting a file area removes its files from disk');
while ((int)$db->val('SELECT COUNT(*) FROM file_areas') > 1) $db->q('DELETE FROM file_areas WHERE id=?', [(int)$db->val('SELECT MAX(id) FROM file_areas')]);
has($s2->send('D ' . $db->val('SELECT id FROM file_areas')), 'the last one', 'the last file area cannot be deleted'); $s2->send('');

// --- deleting an account
$kid = (int)$db->val("SELECT id FROM users WHERE handle_lc='kate libby'"); $pub = (int)$db->val('SELECT COUNT(*) FROM messages m JOIN conferences c ON c.id=m.conf_id WHERE c.is_mail=0 AND m.from_id=?', [$kid]);
$db->insert('messages', ['conf_id' => $mailId, 'from_id' => 1, 'from_name' => 'Sysop', 'to_id' => $kid, 'to_name' => 'Kate Libby', 'subject' => 'private', 'body' => 'y', 'created_at' => time()]);
$s2->seq('U', 'Sysop'); has($s2->send('D'), 'cannot delete your own', 'the sysop cannot delete their own account'); $s2->send('Q');
$s2->seq('U', 'Kate Libby', 'D'); has($s2->send('wrong name'), 'Nothing was deleted', 'deleting needs the handle typed again'); 
$s2->send('D'); has($s2->send('kate libby'), 'Account Kate Libby deleted', 'typing it deletes the account'); $s2->send('');
ok(!$db->val('SELECT 1 FROM users WHERE id=?', [$kid]) && !$db->val('SELECT 1 FROM sessions WHERE user_id=?', [$kid]) && !$db->val('SELECT 1 FROM backup_codes WHERE user_id=?', [$kid]), 'the account, its sessions and backup codes are gone');
ok(!$db->val('SELECT 1 FROM messages WHERE conf_id=? AND (to_id=? OR from_id=?)', [$mailId, $kid, $kid]) && !$db->val("SELECT 1 FROM messages WHERE subject='private'"), 'so is its private mail');
ok((int)$db->val("SELECT COUNT(*) FROM messages m JOIN conferences c ON c.id=m.conf_id WHERE c.is_mail=0 AND m.from_name='Kate Libby' AND m.from_id=0") === $pub, 'public messages stay, under the old name');
has($a->send(''), 'Enter your handle', 'and the deleted caller is disconnected');
$n = new Caller($cfg, $db, '10.1.0.88'); nn_register($n, 'Kate Libby'); ok((int)$db->val("SELECT id FROM users WHERE handle_lc='kate libby'") > $kid, 'the handle can be registered again, as a new account');
