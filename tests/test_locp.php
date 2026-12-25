<?php
// Legend of the Crimson Packet: scripted checks plus a "monkey" that mashes keys to shake out script errors.
[$cfg, $db, $dir] = nn_test_env();
$doorId = (int)$db->val("SELECT id FROM doors WHERE slug='locp'");
$a = new Caller($cfg, $db, '10.3.0.1'); nn_register($a, 'Acid Burn');
$b = new Caller($cfg, $db, '10.3.0.2'); nn_register($b, 'Cereal');
$uid = static fn(string $h) => (int)$db->val('SELECT id FROM users WHERE handle_lc=?', [strtolower($h)]);
$pv = static function (string $h) use ($db, $doorId, $uid): array { return json_decode((string)$db->val('SELECT data FROM door_state WHERE door_id=? AND user_id=?', [$doorId, $uid($h)]), true) ?: []; };
$setv = static function (string $h, array $v) use ($db, $doorId, $uid, $pv): void { $db->update('door_state', ['data' => json_encode($v + $pv($h))], 'door_id=? AND user_id=?', [$doorId, $uid($h)]); };
$plain = static fn(Caller $c): string => preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', (string)$c->last['out']);
$enter = static function (Caller $c): string {
    $out = $c->send('D'); preg_match('/\[\s*(\d+)\]\s+Legend of the Crimson Packet/', $out, $m);
    return $c->send($m[1]);
};

$out = $enter($a);
has($out, 'L E G E N D', 'title screen'); ok(substr_count($a->last['out'], "\x1b_D") >= 6, 'title animation carries frame delays');
has($a->send('E'), 'Choose your calling', 'new player is asked for a class');
$a->send('B'); $a->send('');                       // class, pause
has($a->log, 'A new day in the Realm', 'first entry triggers the daily reset');
has($a->send(''), 'The Town of Backbone', 'town menu');
$p = $pv('Acid Burn'); ok($p['lvl'] === 1 && $p['ff'] === 15 && $p['gold'] === 500 && $p['wpn'] === 1, 'starting stats');
has($a->send('V'), 'Crimping Tool', 'stats screen'); $a->send('');
// shop
$a->send('A'); $a->send('B'); $a->send('1'); has($a->log, 'Anti-Static Bag', 'bought armour'); $a->send('');
ok($pv('Acid Burn')['gold'] === 300 && $pv('Acid Burn')['arm'] === 1, 'gold deducted, armour equipped'); $a->send('R');
// bank
$a->seq('Y', 'D', '100', ''); ok($pv('Acid Burn')['bank'] === 100 && $pv('Acid Burn')['gold'] === 200, 'bank deposit');
has($a->seq('D', 'abc'), 'not an amount', 'a typo at the bank moves nothing'); $a->send('');
$a->seq('W', '0', ''); ok($pv('Acid Burn')['bank'] === 100 && $pv('Acid Burn')['gold'] === 200, 'nor does zero');
$a->seq('W', '9999', ''); ok($pv('Acid Burn')['bank'] === 0 && $pv('Acid Burn')['gold'] === 300, 'asking for more than the balance withdraws the balance');
$a->seq('D', '100', ''); $a->seq('D', '', ''); ok($pv('Acid Burn')['bank'] === 300 && $pv('Acid Burn')['gold'] === 0, 'ENTER deposits everything');
$a->seq('W', '200', '', 'R'); ok($pv('Acid Burn')['bank'] === 100 && $pv('Acid Burn')['gold'] === 200, 'partial withdrawal');
// help is reachable from town, and the shop marks what you carry
has($a->send('?'), 'How to play', 'help opens from the town menu'); has($a->send(''), 'Things nobody tells you', 'help has a second page'); has($a->send(''), 'The Town of Backbone', 'and returns to town');
has($plain($a), 'needed to challenge your master', 'town shows progress towards the next master');
$a->send('K'); has(preg_replace('/\x1b\[[0-9;]*m/', '', $a->send('B')), ' 1* Crimping Tool', 'the shop marks the item you carry'); $a->send(''); $a->send('R');
// forest fight to the end
$a->send('F'); $out = $a->send('L');
$guard = 0;
while (!str_contains($out, 'You have killed') && !str_contains($out, 'You have been killed') && !str_contains($out, 'SOMETHING HAPPENS') && $guard++ < 60) $out = $a->send('A');
ok($guard < 60, 'a forest fight (or event) resolves');
// two of the random events ask a question of their own; answer it so the caller is not left at that prompt
if (str_contains($out, 'Take the bet?')) $out = $a->send('N');
if (str_contains($out, 'You may ask for')) $out = $a->send('S');
// one hunt in ~43 meets the 'lost packet' event, which hands two fights back
ok($pv('Acid Burn')['ff'] === (str_contains($out, 'You gain 2 forest fights') ? 16 : 14), 'forest fight consumed');
// leave cleanly from wherever we are
for ($i = 0; $i < 8 && !str_contains($a->last['out'], 'Door # or command'); $i++) $a->send($a->mode() === 'pause' ? '' : (str_contains($a->last['out'], 'Dark Fiber - your') ? 'R' : 'Q'));

// master fight and level-up maths
$setv('Acid Burn', ['exp' => 150, 'atk' => 5000, 'hp' => 20, 'alive' => 1]);
$enter($a); $a->send('E'); $a->send('T'); has($a->send('Q'), 'You are ready', 'master says ready'); $a->send('');
$a->send('A'); $out = $a->send('A'); has($out, 'You are now level 2', 'beating the master levels you up');
$p = $pv('Acid Burn'); ok($p['lvl'] === 2 && $p['mhp'] === 42 && $p['dfn'] === 4, 'level-up maths match the monster table generator');
$a->send(''); $a->seq('Q');
for ($i = 0; $i < 4 && !str_contains($a->last['out'], 'Door # or command'); $i++) $a->send('');

// PvP: B sleeps in the open, A kills B, B finds out tomorrow
$enter($b); $b->seq('E', 'C', '', ''); $b->seq('Q', '');
$setv('Cereal', ['gold' => 777, 'lvl' => 2]);
$enter($a); $a->send('E'); has($a->send('S'), 'Cereal', 'sleeping warrior is listed');
has($plain($a), '  1  Cereal', 'targets are numbered');
has($a->send('1'), 'Ambush Cereal, level 2?', 'a target can be picked by number, and is confirmed first');
$a->send('N'); ok($pv('Acid Burn')['pf'] === 3, 'declining costs no player fight');
$a->send('S'); has($a->send('cer'), 'Ambush Cereal', 'or by typing the start of a name'); $a->send('Y');
ok($pv('Acid Burn')['pf'] === 2, 'the ambush uses a player fight'); $out = $a->send('A'); for ($i = 0; $i < 5 && !str_contains($out, 'You have slain'); $i++) $out = $a->send('A');
has($out, 'You have slain Cereal', 'PvP win');
ok($pv('Cereal')['alive'] === 0 && $pv('Cereal')['gold'] === 0 && $pv('Cereal')['killedby'] === 'Acid Burn', "victim's state updated");
$a->send(''); has($a->send('D'), 'murdered', 'PvP makes the news'); $a->send(''); $a->seq('Q', '');
$enter($b); has($b->send('E'), 'You are dead', 'victim is dead for the day');
has($plain($b), 'Acid Burn found you asleep', 'and is told at once who did it');
$b->send('Q'); $b->send('');
$setv('Cereal', ['day' => 1]);
$enter($b); has($b->send('E'), 'Acid Burn crept up', 'next day the victim learns who did it');
$b->send(''); $b->seq('Q', '');

// the Crimson Packet
$setv('Acid Burn', ['lvl' => 12, 'atk' => 900000, 'mhp' => 9000, 'hp' => 9000, 'ff' => 50]);
$enter($a); $a->send('E'); $a->send('F');
for ($i = 0; $i < 40; $i++) { $out = $a->send('S'); if (str_contains($out, 'lair of the CRIMSON')) break; $a->send(''); }
has($out, 'I AM EVERY FRAME', 'the lair can be found at level 12');
$a->send('F'); $out = $a->send('A');
has($out, 'you wake at the town gate', 'purging the Packet');
$p = $pv('Acid Burn'); ok($p['purges'] === 1 && $p['lvl'] === 1 && $p['atk'] === 12 && $p['sk'] === 1, 'hero restarts with a bonus and a novice\'s skill uses');
// a warrior killed while they are in the game is sent to the graveyard at the next menu
$a->send(''); $setv('Acid Burn', ['alive' => 0, 'killedby' => 'Cereal']);
has($a->send('F'), 'Cereal found you asleep', 'a warrior killed while playing cannot carry on');
has($plain($a), 'You are dead', 'they see the graveyard');
$setv('Acid Burn', ['alive' => 1, 'killedby' => 0, 'inn' => 1]); $a->send('Q'); $enter($a); $a->send('E');
has($a->send('Q'), 'your room at the Dropped Packet', 'quitting with a room booked says you are safe'); $a->send(''); $setv('Acid Burn', ['inn' => 0]);
$enter($a); $a->send('E');
$a->send(''); $a->seq('Q', '');
$enter($b); has($b->last['out'] ? preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $b->last['out']) : '', 'Last hero: Acid Burn', 'title screen credits the hero'); $b->seq('Q', '');

// monkey test: thousands of random key presses must never produce a door error or a PHP exception
mt_srand(42);
$m = new Caller($cfg, $db, '10.3.0.9'); nn_register($m, 'Monkey');
$turns = 0; $errors = 0; $keys = str_split('EFLLLLAAAAAASRHVKABYDWITGQMNYHSD1234567890');
for ($round = 0; $round < 12; $round++) {
    $setv('Monkey', ['day' => 0, 'alive' => 1, 'lvl' => mt_rand(1, 12), 'gold' => mt_rand(0, 900000), 'gems' => mt_rand(0, 6), 'exp' => mt_rand(0, 9000000), 'wpn' => mt_rand(0, 15), 'arm' => mt_rand(0, 15)] );
    $enter($m);
    for ($i = 0; $i < 400; $i++) {
        $mode = $m->mode();
        $in = $mode === 'pause' ? '' : ($mode === 'line' ? (mt_rand(0, 2) ? (string)mt_rand(0, 20) : 'acid') : $keys[mt_rand(0, count($keys) - 1)]);
        $out = $m->send($in); $turns++;
        if (str_contains($out, 'Door error')) { $errors++; echo '    ' . trim(substr($out, strpos($out, 'Door error'), 160)) . "\n"; }
        if (str_contains($out, 'Door # or command')) break;
    }
    for ($i = 0; $i < 6 && !str_contains($m->last['out'], 'Door # or command'); $i++) $m->send('', ['hello' => true]) && $m->send('D');
    $m->send('Q');
}
ok($errors === 0, "monkey test: $turns random turns without a door error");
$p = $pv('Monkey'); ok(is_int($p['hp']) && $p['hp'] >= 0 && $p['gold'] >= 0 && $p['bank'] >= 0, 'stats stay sane (no negative gold or hit points)');

// --- the warrior list and the title count only real warriors, and an empty list says so
[$cfg2, $db2] = nn_test_env();
$v = new Caller($cfg2, $db2, '10.9.0.1'); nn_register($v, 'Visitor');
$o = $v->send('D'); preg_match('/\[\s*(\d+)\]\s+Legend of the Crimson Packet/', $o, $mm);
has($v->send($mm[1]), '0 warrior(s)', 'the title does not count a visitor as a warrior');
has($v->send('L'), 'No warrior has entered the realm yet', 'an empty warrior list says so');
