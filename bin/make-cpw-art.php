#!/usr/bin/env php
<?php
// Regenerates the art for Crimson Packet Wars into doors/cpw/art/ (everything there is generated).  Run: php bin/make-cpw-art.php
$out = dirname(__DIR__) . '/doors/cpw/art';
$G = [
 'A'=>[" ██ ","█  █","████","█  █","█  █"], 'C'=>[" ███","█   ","█   ","█   "," ███"], 'E'=>["████","█   ","███ ","█   ","████"],
 'I'=>["███"," █ "," █ "," █ ","███"], 'K'=>["█  █","█ █ ","██  ","█ █ ","█  █"], 'M'=>["█   █","██ ██","█ █ █","█   █","█   █"],
 'N'=>["█  █","██ █","█ ██","█  █","█  █"], 'O'=>[" ██ ","█  █","█  █","█  █"," ██ "], 'P'=>["███ ","█  █","███ ","█   ","█   "],
 'R'=>["███ ","█  █","███ ","█ █ ","█  █"], 'S'=>[" ███","█   "," ██ ","   █","███ "], 'T'=>["█████","  █  ","  █  ","  █  ","  █  "],
 'W'=>["█   █","█   █","█ █ █","██ ██","█   █"], ' '=>["  ","  ","  ","  ","  "],
];
function banner(string $text, array $G, array $colours, string $gap = ' '): array {
    $rows = [];
    for ($r = 0; $r < 5; $r++) { $l = ''; foreach (str_split($text) as $ch) $l .= $G[$ch][$r] . $gap; $rows[] = [$colours[$r], rtrim($l)]; }
    $w = max(array_map(static fn($x) => mb_strlen($x[1]), $rows));                       // one indent for the whole word
    foreach ($rows as &$x) $x = str_repeat(' ', max(0, intdiv(79 - $w, 2))) . $x[0] . $x[1];
    return $rows;
}
function centre(string $colour, string $s, int $w = 79): string { return str_repeat(' ', max(0, intdiv($w - mb_strlen($s), 2))) . $colour . $s; }

// ---- title: the name over a strip of the Net
$t = ['|CL', centre('|08', '·  ·   ·  the Net is open  ·  trade  ·  raid  ·  survive  ·   ·  ·')];
foreach (banner('CRIMSON PACKET', $G, ['|12', '|12', '|12', '|04', '|04']) as $l) $t[] = $l;
$t[] = '';
foreach (banner('WARS', $G, ['|15', '|15', '|07', '|07', '|08'], '   ') as $l) $t[] = $l;
$t[] = '';
$t[] = centre('|03', '[01]━━━━[04]━━━━[07]━━━━[11]╍╍╍╍[19]╍╍╍╍[25]┄┄┄┄[42]┄┄┄┄[??]');
$t[] = centre('|08', 'backbone              open net              darknet');
file_put_contents("$out/title.ans", implode("\n", $t) . "|07\n");

// ---- hop animation: a packet crossing a link
$a = '';
$w = 44;
for ($i = 0; $i <= 8; $i++) {
    $p = intdiv($i * ($w - 3), 8);
    $line = str_repeat('━', $p) . '|15▐█▌|08' . str_repeat('━', $w - 3 - $p);
    $a .= "@frame 45\n  |03[|11>>|03]|08" . $line . "|03[|11  |03]\n";
}
file_put_contents("$out/hop.anim", $a);

// ---- the Hive
$hive = [
 '                 |04▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄',
 '               |04▄█|12 45 00 FF 11 |04██|12 DE AD BE EF |04██|12 C0 FF EE 13 |04█▄',
 '             |04▄██|12 0A 13 37 C0 |04████|12 8B AD F0 0D |04████|12 FA CE AC 1D |04██▄',
 '            |04████▀▀▀▀▀▀▀▀▀▀▀▀██████▀▀▀▀▀▀▀▀▀▀▀▀██████▀▀▀▀▀▀▀▀▀▀▀████',
 '            |04███|14  ◉      ◉  |04████|14  ◉      ◉  |04████|14  ◉      ◉ |04███',
 '             |04▀██▄▄▄▄▄▄▄▄▄▄▄████▄▄▄▄▄▄▄▄▄▄▄▄████▄▄▄▄▄▄▄▄▄▄▄██▀',
 '               |04▀▀|12▼ ▼ ▼ ▼ ▼ ▼|04▀▀▀▀|12▼ ▼ ▼ ▼ ▼ ▼|04▀▀▀▀|12▼ ▼ ▼ ▼ ▼ ▼|04▀▀',
 centre('|12', 'T H E   H I V E'),
 centre('|08', 'where every dropped packet since the first one went to wait'),
];
file_put_contents("$out/hive.ans", implode("\n", $hive) . "|07\n");

// ---- the Core Exchange sign
$core = [
 '  |01╔═══════════════════════════════════════════════════════════════════════════╗',
 '  |01║ |11▓▓ |15T H E   C O R E   E X C H A N G E |11▓▓  |03rigs · slots · daemons · shields |01║',
 '  |01╚═══════════════════════════════════════════════════════════════════════════╝',
];
file_put_contents("$out/core.ans", implode("\n", $core) . "|07\n");

// ---- a rig coming apart
$a = '';
foreach ([['|15', '   ▐█▌   '], ['|14', '  ·▐█▌·  '], ['|12', ' · ▒█▒ · '], ['|04', '·  ░▒░  ·'], ['|08', '   · ·   '], ['|08', '         ']] as [$c, $f]) $a .= "@frame 110\n" . centre($c, $f, 60) . "\n";
file_put_contents("$out/boom.anim", $a);
foreach (glob("$out/*") as $f) foreach (file($f) as $l) { $v = mb_strlen(preg_replace('/\|\d\d|\|CL|@frame.*/', '', rtrim($l, "\n"))); if ($v > 79) { fwrite(STDERR, "$f: line is $v columns\n"); exit(1); } }
echo "wrote " . count(glob("$out/*")) . " files\n";
