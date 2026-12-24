<?php
use NN\Door\Compiler;
use NN\Door\Package;

[$cfg, $db, $dir] = nn_test_env();
ok($db->val("SELECT COUNT(*) FROM doors WHERE owner_id=0") == 3, 'bundled doors (example, locp, cpw) install as global doors');
$a = new Caller($cfg, $db, '10.2.0.1'); nn_register($a, 'Acid Burn');
$b = new Caller($cfg, $db, '10.2.0.2'); nn_register($b, 'Cereal');
$doorNo = static function (Caller $c, string $name): string {
    $out = $c->send('D');
    preg_match('/\[\s*(\d+)\]\s+' . preg_quote($name, '/') . '/', $out, $m);
    return $m[1] ?? '0';
};

// --- example door end to end
$n = $doorNo($a, 'Port Scanner Pete');
has($a->send($n), 'Port Scanner Pete has locked himself out', 'example door starts');
$a->send('P'); ok($a->mode() === 'line', 'door asks for line input');
$st = json_decode($db->one('SELECT state FROM sessions WHERE user_id=?', [(int)$db->val("SELECT id FROM users WHERE handle_lc='acid burn'")])['state'], true);
$port = $st['door']['t']['port'];
has($a->send((string)($port == 1 ? 2 : 1)), $port == 1 ? 'lower' : 'higher', 'door gives a hint');
has($a->send((string)$port), 'OPEN!', 'door detects the win');
has($a->log, 'new board record', 'global variable set');
$a->send(''); has($a->send('H'), 'Acid Burn', 'hall of fame lists the player'); $a->send('');
has($a->send('N'), 'set a new record', 'door news'); $a->send('');
has($a->send('Q'), 'Come back when', 'door exits'); $a->send('');
$state = json_decode($db->val('SELECT data FROM door_state WHERE user_id>0'), true);
ok(($state['wins'] ?? 0) === 1 && ($state['games'] ?? 0) === 1, 'player variables persisted');
$a->send((string)$n); has($a->log, 'Wins: 1', 'state survives leaving and re-entering'); $a->seq('Q', '');

// --- a caller uploads their own door
$mk = static function (array $files) use ($dir): string {
    $zip = new ZipArchive(); $path = "$dir/tmp/" . bin2hex(random_bytes(4)) . '.zip';
    $zip->open($path, ZipArchive::CREATE);
    foreach ($files as $name => $body) $zip->addFromString($name, $body);
    $zip->close(); return $path;
};
$manifest = "---\nname: My Door\nid: mine\nversion: 0.1\nauthor: me\ndescription: test door\n---\n";
$upload = static function (Caller $c, string $zip): string { $c->send('U'); return $c->send('', ['upload' => ['name' => 'door.zip', 'tmp' => $zip, 'size' => filesize($zip)]]); };
$a->send('D');
has($upload($a, $mk(['door.md' => $manifest, 'scenes/a.md' => "# start\n|14Hi {u.name}, visit {visits + 1}\n@set visits += 1\n@pause\n@exit\n"])), 'passed validation', 'valid user door installs');
$a->send('');
$n = $doorNo($a, 'My Door'); ok($n !== '0', 'uploader sees their door');
has($a->send($n), 'Hi Acid Burn, visit 1', 'user door runs'); $a->seq('', '');
ok($doorNo($b, 'My Door') === '0', 'other callers do not see a private door');
$b->send('Q');
// wrapped in a folder, as people usually zip things
has($upload($a, $mk(['mydoor/door.md' => $manifest, 'mydoor/scenes/a.md' => "# start\nv2\n@exit\n"])), 'passed validation', 'zip with one wrapping folder is accepted (upgrade in place)');
ok($db->val("SELECT COUNT(*) FROM doors WHERE slug='mine'") == 1, 'same id replaces the old version');
$a->send('');

// --- the validator
$bad = [
    'path traversal' => [['door.md' => $manifest, '../../evil.md' => 'x', 'scenes/a.md' => "# start\n@exit\n"], 'unsafe path'],
    'php file' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n@exit\n", 'shell.php' => '<?php system($_GET[0]);'], 'not allowed'],
    'php disguised in scenes' => [['door.md' => $manifest, 'scenes/a.php' => '<?php'], 'not allowed'],
    'escape sequence in a scene' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n\x1b]52;c;aGk=\x07clipboard\n@exit\n"], 'control/escape'],
    'OSC in art' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n@art x\n@exit\n", 'art/x.ans' => "\x1b]0;pwned\x07"], 'escape sequences'],
    'unknown directive' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n@exec rm -rf /\n"], 'unknown directive @exec'],
    'unknown function' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n{system(\"id\")}\n"], 'unknown function system'],
    'jump to nowhere' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n@goto nowhere\n"], "unknown scene 'nowhere'"],
    'write to read-only' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n@set u.level = 255\n"], 'read-only'],
    'no manifest' => [['scenes/a.md' => "# start\n@exit\n"], 'door.md'],
    'unclosed block' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n@if 1\nhi\n"], 'unclosed'],
    'missing art' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n@art ghost\n"], 'no art/ghost'],
    'oversize file' => [['door.md' => $manifest, 'scenes/a.md' => "# start\n" . str_repeat("line of text\n", 12000)], 'larger than'],
];
foreach ($bad as $what => [$files, $expect]) {
    $out = $upload($a, $mk($files));
    ok(str_contains($out, 'NOT installed') && str_contains($out, $expect), "validator refuses: $what");
    while ($a->mode() !== 'line') $a->send('');
}
file_put_contents("$dir/tmp/fake.zip", 'this is not a zip');
has($upload($a, "$dir/tmp/fake.zip"), 'not a readable .zip', 'garbage upload refused'); $a->send('');
ok(!glob("$dir/doors/*/*.php") && !is_file(dirname($dir) . '/evil.md'), 'nothing hostile reached the disk');

// runtime guards
has($upload($a, $mk(['door.md' => str_replace('mine', 'loop', $manifest), 'scenes/a.md' => "# start\n@while 1\n@set t.x += 1\n@end\n"])), 'passed validation', 'an endless loop cannot be detected statically...');
$a->send(''); $n = $doorNo($a, 'My Door');
$nums = []; preg_match_all('/\[\s*(\d+)\]\s+My Door/', $a->last['out'] ? preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $a->last['out']) : '', $nums);
$found = false;
foreach ($nums[1] as $x) { $o = $a->send($x); if (str_contains($o, 'ran too long')) $found = true; while ($a->mode() !== 'line') $a->send(''); }
ok($found, '...but the runtime stops it');
for ($i = 0; $i < 6; $i++) { $r = Package::installDir($db, $dir, dirname(__DIR__) . '/doors/example', 999); $db->q("UPDATE doors SET slug=? WHERE owner_id=999 AND slug='example'", ["x$i"]); }
ok(!$r['ok'] && str_contains($r['errors'][0], 'already have'), 'per-caller door limit');
$a->seq('X', '1'); has($a->log, 'not one of your doors', 'callers cannot delete global doors'); $a->send('');

// --- unit: compiler details
$c = new Compiler(); $src = "$dir/tmp/src"; mkdir("$src/scenes", 0700, true);
file_put_contents("$src/door.md", $manifest);
file_put_contents("$src/scenes/a.md", "# start\n@if 0\nA\n@elif 1\nB\n@else\nC\n@end\n@set t.i = 0\n@while t.i < 3\n{t.i}\\\n@set t.i += 1\n@end\n\n{{literal}} **bold**\n@exit\n");
$out = $c->compile($src); ok($out !== null, 'control-flow sample compiles: ' . implode(';', $c->errors));
Package::installDir($db, $dir, $src, (int)$db->val("SELECT id FROM users WHERE handle_lc='cereal'"));
$n = $doorNo($b, 'My Door'); $o = $b->send($n);
has($o, "B\r\n012\r\n{literal} bold", 'if/elif/else, while, interpolation and markdown behave');

// --- sharing: a caller's door is private until its owner shares it
$menu = static function (Caller $c): string { $c->send(null, ['hello' => true]); $c->send('D'); return preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', (string)$c->last['out']); };
$numOf = static function (string $screen, string $name): string { return preg_match('/\[\s*(\d+)\]\s+' . preg_quote($name, '/') . '/', $screen, $m) ? $m[1] : '0'; };
$shareMan = "---\nname: Share Me\nid: shareme\nversion: 0.1\nauthor: me\ndescription: sharing test\n---\n";
$menu($a); has($upload($a, $mk(['door.md' => $shareMan, 'scenes/a.md' => "# start\n|14Hello {u.name}, visit {visits + 1}\n@set visits += 1\n@pause\n@exit\n"])), 'passed validation', 'door to share installs');
$sid = (int)$db->val("SELECT id FROM doors WHERE slug='shareme'");
ok((int)$db->val('SELECT shared FROM doors WHERE id=?', [$sid]) === 0, 'a new door starts private');
$s = $menu($a); has($s, 'Share Me', 'owner sees it'); has($s, '(private)', 'marked private');
ok($numOf($menu($b), 'Share Me') === '0', 'another caller does not see it');
// only the owner can share, and only their own door
$b->send('S'); has($b->send('1'), 'not one of your doors', 'a caller cannot share a door that is not theirs'); $b->send('');
$s = $menu($a); $a->send('S'); has($a->send($numOf($s, 'Share Me')), 'is now shared', 'owner shares the door'); $a->send('');
has($menu($a), '(shared)', 'owner sees it marked shared');
$s = $menu($b); $n = $numOf($s, 'Share Me'); ok($n !== '0', 'now every caller sees it'); has($s, 'by Acid Burn', 'with the author\'s handle'); has($s, 'Doors shared by other callers', 'in its own section');
has($b->send($n), 'was written by the caller Acid Burn', 'launching it first says who wrote it');
has($b->last['out'], 'never asks for your password', 'and warns about passwords');
has($b->send(''), 'Hello Cereal, visit 1', 'then the shared door runs for the other caller');
$b->seq('', ''); $s = $menu($b); $b->send($numOf($s, 'Share Me')); has($b->send(''), 'visit 2', 'each caller has their own saved state');
$s = $menu($a); has($a->send($numOf($s, 'Share Me')), 'Hello Acid Burn, visit 1', 'the owner goes straight in, with their own state'); $a->seq('', '');
// the visitor cannot delete or unshare it
$s = $menu($b); $b->send('X'); has($b->send($numOf($s, 'Share Me')), 'not one of your doors', 'a visitor cannot delete a shared door'); $b->send('');
$s = $menu($b); $b->send('S'); has($b->send($numOf($s, 'Share Me')), 'not one of your doors', 'nor unshare it'); $b->send('');
// the sysop's switch hides it from everyone but the owner, even mid-game
$s = $menu($b); $b->send($numOf($s, 'Share Me')); $b->send('');                    // b is inside the door, at its pause
$db->update('doors', ['enabled' => 0], 'id=?', [$sid]);
has($b->send(''), 'Door # or command', 'a door switched off by the sysop ends for visitors at once');
ok($numOf($menu($b), 'Share Me') === '0', 'and is no longer listed for them');
has($menu($a), 'switched off by the sysop', 'the owner is told why');
$db->update('doors', ['enabled' => 1], 'id=?', [$sid]);
// an upgrade keeps the sharing choice; unsharing makes it private again and keeps the saves
$menu($a); has($upload($a, $mk(['door.md' => str_replace('0.1', '0.2', $shareMan), 'scenes/a.md' => "# start\nv2 visit {visits + 1}\n@set visits += 1\n@pause\n@exit\n"])), 'passed validation', 'owner uploads a new version');
ok((int)$db->val('SELECT shared FROM doors WHERE id=?', [$sid]) === 1, 'an upgrade keeps the door shared');
$s = $menu($b); $b->send($numOf($s, 'Share Me')); has($b->send(''), 'v2 visit 4', 'visitors get the new version with their old saves');
$s = $menu($a); $a->send('S'); has($a->send($numOf($s, 'Share Me')), 'is private again', 'owner unshares');
has($b->send(''), 'Door # or command', 'a visitor inside an unshared door is returned to the menu');
ok($numOf($menu($b), 'Share Me') === '0', 'and it is gone from their list');
ok((int)$db->val('SELECT COUNT(*) FROM door_state WHERE door_id=? AND user_id>0', [$sid]) === 2, 'saved games survive unsharing');
// the full reference can be read inside the BBS
$menu($a); $out = $a->send('R');
has($out, 'How to write a door for', 'R pages the DoorScript reference'); has($out, 'scenes/*.md', 'with its content');
ok(!str_contains($out, 'id: example'), 'without the manifest header');
$ref = NN\Screens\Doors::reference();
ok(max(array_map(static fn($l) => mb_strlen(NN\Ansi::strip($l)), $ref)) <= 79, 'every reference line fits an 80-column screen');
ok(str_contains(implode("\n", $ref), 'Private or shared'), 'the reference explains sharing');
has(implode("\n", array_map('rtrim', file(dirname(__DIR__) . '/app/art/doorhelp.ans'))), 'Getting your door onto the board', 'the help screen explains uploading');

// bundled art must fit an 80-column screen (the example door's banner once ran to 89 columns)
foreach (array_merge(glob(dirname(__DIR__) . '/doors/*/art/*'), glob(dirname(__DIR__) . '/app/art/*')) as $f) {
    $w = max(array_map(static fn($l) => mb_strlen(preg_replace('/\x1b\[[0-9;]*[A-Za-z]|@frame.*/', '', NN\Ansi::strip(rtrim($l, "\r\n")))), file($f)));
    ok($w <= 79, 'art fits 80 columns: ' . substr($f, strlen(dirname(__DIR__)) + 1) . " ($w)");
}
