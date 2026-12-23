#!/usr/bin/env php
<?php
// Regenerates the generated LoCP art (title lettering + the packet-fragment dragon) into doors/locp/art/.
// Everything in doors/locp/art/ comes from this script, so edit here rather than the output files.  Run:  php bin/make-locp-art.php
$out = dirname(__DIR__) . '/doors/locp/art';
$G = [
 'A'=>[" ██ ","█  █","████","█  █","█  █"], 'C'=>[" ███","█   ","█   ","█   "," ███"], 'D'=>["███ ","█  █","█  █","█  █","███ "],
 'E'=>["████","█   ","███ ","█   ","████"], 'I'=>["███"," █ "," █ "," █ ","███"], 'K'=>["█  █","█ █ ","██  ","█ █ ","█  █"],
 'M'=>["█   █","██ ██","█ █ █","█   █","█   █"], 'N'=>["█  █","██ █","█ ██","█  █","█  █"], 'O'=>[" ██ ","█  █","█  █","█  █"," ██ "],
 'P'=>["███ ","█  █","███ ","█   ","█   "], 'R'=>["███ ","█  █","███ ","█ █ ","█  █"], 'S'=>[" ███","█   "," ██ ","   █","███ "],
 'T'=>["█████","  █  ","  █  ","  █  ","  █  "], ' '=>["  ","  ","  ","  ","  "],
];
function banner(string $text, array $G, array $rowColours): array {
    $rows = [];
    for ($r = 0; $r < 5; $r++) { $l = ''; foreach (str_split($text) as $ch) $l .= $G[$ch][$r] . ' '; $rows[] = $rowColours[$r] . rtrim($l); }
    return $rows;
}
function centre(string $s, int $w = 79): string { $v = mb_strlen(preg_replace('/\|\d\d/', '', $s)); return str_repeat(' ', max(0, intdiv($w - $v, 2))) . $s; }

// The Crimson Packet: a dragon whose body is made of hex dumps. Mask legend:
//   # body (hex bytes)   @ eye   ^ tooth/claw   * fire   = fire core   < spark   ~ smoke   . wing membrane
$mask = [
'                                   ..                    ..             ',
'                                 ..##..                ..##..           ',
'                    ####       ..######..            ..######..         ',
'       ~          ###@####    ..########..    ##    ..########..        ',
'     * * ~      ###########   .############. ####  .############.       ',
'   * *** *   ################################################           ',
'  ***===**<<##################################################          ',
'   * *** *   ####^#^#^#########################################    ##   ',
'     * *       ^      ########################################### ####  ',
'                         ########################################    ## ',
'                          ####################################       #  ',
'                         #####   ########        ########  #####        ',
'                        ####      ######          ######     ####       ',
'                       ####       #####           #####       ####      ',
'                      ^^^^^      ^^^^^^          ^^^^^^      ^^^^^      ',
];
$hex = 'DEADBEEF0A1337C0FFEE4500FF11AC1DFACE8BADF00D7E570800450000C0A80101';
function dragon(array $mask, string $hex, bool $fire, bool $eyeOpen): array {
    $rows = []; $h = 0;
    foreach ($mask as $y => $line) {
        $o = ''; $cur = '';
        $n = strlen($line);
        for ($x = 0; $x < $n; $x++) {
            $c = $line[$x]; $col = ''; $ch = ' ';
            switch ($c) {
                case '#': $col = (($x + $y * 3) % 7 < 2) ? '|12' : '|04'; $ch = $hex[$h++ % strlen($hex)]; break;
                case '.': $col = '|04'; $ch = '░'; break;
                case '@': $col = $eyeOpen ? '|14' : '|04'; $ch = $eyeOpen ? '◘' : '─'; break;
                case '^': $col = '|15'; $ch = $y > 10 ? '▼' : '▼'; break;
                case '*': if ($fire) { $col = '|12'; $ch = '▒'; } break;
                case '=': if ($fire) { $col = '|14'; $ch = '█'; } break;
                case '<': if ($fire) { $col = '|14'; $ch = '≈'; } break;
                case '~': if ($fire) { $col = '|08'; $ch = '░'; } break;
            }
            if ($ch !== ' ' && $col !== $cur) { $o .= $col; $cur = $col; }
            $o .= $ch;
        }
        $rows[] = rtrim($o);
    }
    return $rows;
}

$title = ['|CL' . centre('|08·  ·   ·  |07L E G E N D    O F    T H E|08  ·   ·  ·')];
foreach (banner('CRIMSON PACKET', $G, ['|12', '|12', '|12', '|04', '|04']) as $r) $title[] = centre($r);
file_put_contents("$out/title.ans", implode("\n", $title) . "|07\n");

// Title animation: the dragon idles (eye blink + fire flicker) under the static lettering.
$frames = [[true, true, 260], [false, true, 220], [true, true, 240], [true, false, 120], [false, true, 200], [true, true, 260]];
$anim = '';
foreach ($frames as [$fire, $eye, $ms]) { $anim .= "@frame $ms\n"; foreach (dragon($mask, $hex, $fire, $eye) as $r) $anim .= '    ' . $r . "\n"; }
file_put_contents("$out/dragon.anim", $anim);
file_put_contents("$out/lair.ans", implode("\n", array_map(fn($r) => '    ' . $r, dragon($mask, $hex, false, true))) . "|07\n");

// Dragon defeated: the hex body breaks up into fragments, frame by frame.
$anim = '';
mt_srand(1337);
foreach ([0, 20, 45, 70, 90, 100] as $pct) {
    $anim .= "@frame 240\n";
    foreach (dragon($mask, $hex, false, false) as $r) {
        $plain = ''; 
        $parts = preg_split('/(\|\d\d)/', $r, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $p) {
            if (preg_match('/^\|\d\d$/', $p)) { $plain .= $pct >= 70 ? '|08' : $p; continue; }
            foreach (mb_str_split($p) as $ch) $plain .= ($ch !== ' ' && mt_rand(1, 100) <= $pct) ? (mt_rand(0, 3) ? ' ' : '·') : $ch;
        }
        $anim .= '    ' . $plain . "\n";
    }
}
file_put_contents("$out/purge.anim", $anim);

// ---- town: a skyline of server racks with status LEDs
mt_srand(2026);
$racks = [8, 6, 10, 6, 9, 7, 8, 6]; $led = ['|10', '|10', '|10', '|14', '|12', '|10', '|08'];
$sky = '|01'; for ($i = 0; $i < 76; $i++) $sky .= mt_rand(0, 13) ? ' ' : (mt_rand(0, 2) ? '·' : '|15*|01');
$rows = [$sky, '', '', '', ''];
foreach ($racks as $w) {
    $tall = mt_rand(0, 1);
    $rows[1] .= '  ' . ($tall ? '|08' . str_repeat('▄', $w) : str_repeat(' ', $w));
    for ($r = 2; $r <= 4; $r++) {
        if ($r === 2 && !$tall) { $rows[$r] .= '  |08' . str_repeat('▄', $w); continue; }
        $cell = '  |08█';
        for ($x = 0; $x < $w - 2; $x++) $cell .= ($x % 2 === 0) ? $led[mt_rand(0, 6)] . '■' : ' ';
        $rows[$r] .= $cell . '|08█';
    }
}
$rows[] = '|06 ' . str_repeat('▀', 76);
$rows[] = centre('|10T H E   T O W N   O F   B A C K B O N E');
$rows[] = '';
file_put_contents("$out/town.ans", implode("\n", $rows) . "\n");

// ---- forest: dark fiber "trees" with red glints
$rows = [];
$trunks = []; for ($x = 3; $x < 76; $x += mt_rand(5, 9)) $trunks[] = $x;
for ($r = 0; $r < 6; $r++) {
    $l = ''; $cur = '';
    for ($x = 0; $x < 76; $x++) {
        $near = 99; foreach ($trunks as $t) $near = min($near, abs($t - $x));
        $col = ''; $ch = ' ';
        if ($r < 3) {
            if ($near <= 3 - $r + mt_rand(0, 1)) { $ch = ['▓', '▒', '░'][min(2, $near)]; $col = mt_rand(0, 17) ? ($near ? '|02' : '|10') : '|04'; }
        } elseif ($near === 0) { $ch = '║'; $col = '|06'; }
        elseif ($r === 5 && !mt_rand(0, 6)) { $ch = ['.', ',', '·'][mt_rand(0, 2)]; $col = '|08'; }
        elseif ($near === 2 && !mt_rand(0, 4)) { $ch = '│'; $col = '|03'; }
        if ($ch !== ' ' && $col !== $cur) { $l .= $col; $cur = $col; }
        $l .= $ch;
    }
    $rows[] = ' ' . rtrim($l);
}
$rows[] = centre('|02T H E   F O R E S T   O F   D A R K   F I B E R');
$rows[] = '';
file_put_contents("$out/forest.ans", implode("\n", $rows) . "\n");

// ---- inn sign and tombstone
$sign = '|14▄▀▄ |15T H E   D R O P P E D   P A C K E T   I N N |14▄▀▄';
file_put_contents("$out/inn.ans", implode("\n", [
    '|06      ╔' . str_repeat('═', 62) . '╗',
    '|06      ║' . str_pad('', 0) . centre($sign, 62) . str_repeat(' ', 62 - mb_strlen(preg_replace('/\|\d\d/', '', centre($sign, 62)))) . '|06║',
    '|06      ╚════╤' . str_repeat('═', 52) . '╤════╝',
    '|08           │  |07Warm beer, cold logic, no questions asked.        |08│',
    '', '']) . "\n");
file_put_contents("$out/grave.ans", implode("\n", [
    '', '|08                           ▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄', '|08                         ▄█               █▄', '|08                         █     |07R . I . P|08     █',
    '|08                         █                 █', '|08                         █   |12NO  CARRIER|08   █', '|08                         █                 █',
    '|02              ░▒░░▒▒░▒▒░▒|08█▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄▄█|02▒░▒▒░░▒▒░▒░', '', '']) . "\n");

// ---- small animations
$a = '';
foreach ([1, 2, 3, 4, 5, 4, 5] as $i => $n) {
    $a .= "@frame 110\n";
    $a .= '    |04' . str_repeat('░', $n * 6) . "\n";
    $a .= '  |12▓▓' . ($i % 2 ? '|14' : '|12') . str_repeat('█', $n * 7) . '|14' . str_repeat('≈', $n) . "\n";
    $a .= '    |04' . str_repeat('░', $n * 6) . "\n";
}
file_put_contents("$out/breath.anim", $a);
$a = '';
foreach ([[1, 0, 1, 0, '♪'], [1, 1, 0, 1, '♫'], [1, 0, 1, 1, '♪ ♫'], [1, 1, 1, 0, '♫ ♪ ♫']] as [$cd, $rd, $sd, $tr, $notes]) {
    $on = fn(bool $b, string $c, string $l) => ($b ? $c : '|08') . '■ ' . ($b ? '|07' : '|08') . $l . '  ';
    $a .= "@frame 150\n     " . $on($cd, '|10', 'CD') . $on(true, '|10', 'OH') . $on($rd, '|12', 'RD') . $on($sd, '|12', 'SD') . $on($tr, '|14', 'TR') . ' |11' . $notes . "\n";
}
file_put_contents("$out/modem.anim", $a);
$a = '';
for ($i = 0; $i <= 6; $i++) {
    $a .= "@frame 110\n";
    $a .= '        ' . ($i % 2 ? '|14' : '|15') . '*   *   *    L E V E L   U P    *   *   *' . "\n";
    $a .= '        |08[' . '|10' . str_repeat('█', $i * 7) . '|08' . str_repeat('░', 42 - $i * 7) . '|08]' . "\n";
}
file_put_contents("$out/levelup.anim", $a);
echo "wrote " . implode(' ', array_map('basename', glob("$out/*"))) . "\n";
