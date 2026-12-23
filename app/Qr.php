<?php
declare(strict_types=1);
namespace NN;

/**
 * Minimal QR Code encoder: byte mode, error-correction level L, versions 1-10 (up to 271 bytes).
 * Enough for an otpauth:// URI. Rendered with half-block characters so it fits a text screen.
 */
final class Qr
{
    // version => [ec codewords per block, [[blocks, data codewords], ...]]
    private const BLOCKS = [
        1 => [7, [[1, 19]]], 2 => [10, [[1, 34]]], 3 => [15, [[1, 55]]], 4 => [20, [[1, 80]]], 5 => [26, [[1, 108]]],
        6 => [18, [[2, 68]]], 7 => [20, [[2, 78]]], 8 => [24, [[2, 97]]], 9 => [30, [[2, 116]]], 10 => [18, [[2, 68], [2, 69]]],
    ];
    private const ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

    /** @return bool[][] module matrix [y][x], true = dark */
    public static function encode(string $data): array
    {
        $len = strlen($data);
        $ver = 0;
        foreach (self::BLOCKS as $v => [$ec, $groups]) {
            $cap = 0;
            foreach ($groups as [$n, $dc]) $cap += $n * $dc;
            if ($len + ($v < 10 ? 2 : 3) <= $cap) { $ver = $v; break; }
        }
        if (!$ver) throw new \InvalidArgumentException('QR payload too long');
        [$ecLen, $groups] = self::BLOCKS[$ver];
        $dataCap = 0;
        foreach ($groups as [$n, $dc]) $dataCap += $n * $dc;

        // bit stream: mode 0100, length, bytes, terminator, pad
        $bits = '0100' . str_pad(decbin($len), $ver < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $len; $i++) $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        $bits .= str_repeat('0', min(4, $dataCap * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $cw = array_map('bindec', str_split($bits, 8));
        for ($p = 0; count($cw) < $dataCap; $p ^= 1) $cw[] = $p ? 0x11 : 0xEC;

        // split into blocks, add Reed-Solomon, interleave
        $gen = self::rsDivisor($ecLen);
        $blocks = []; $ecs = []; $off = 0;
        foreach ($groups as [$n, $dc]) {
            for ($b = 0; $b < $n; $b++) {
                $blk = array_slice($cw, $off, $dc); $off += $dc;
                $blocks[] = $blk; $ecs[] = self::rsRemainder($blk, $gen);
            }
        }
        $final = [];
        $maxDc = max(array_map('count', $blocks));
        for ($i = 0; $i < $maxDc; $i++) foreach ($blocks as $blk) if (isset($blk[$i])) $final[] = $blk[$i];
        for ($i = 0; $i < $ecLen; $i++) foreach ($ecs as $e) $final[] = $e[$i];

        // function patterns
        $size = $ver * 4 + 17;
        $m = array_fill(0, $size, array_fill(0, $size, false));
        $fn = $m;
        $set = static function (int $x, int $y, bool $dark) use (&$m, &$fn, $size): void {
            if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) return;
            $m[$y][$x] = $dark; $fn[$y][$x] = true;
        };
        for ($i = 0; $i < $size; $i++) { $set(6, $i, $i % 2 === 0); $set($i, 6, $i % 2 === 0); }
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $d = max(abs($dx), abs($dy));
                $set($cx + $dx, $cy + $dy, $d !== 2 && $d !== 4);
            }
        }
        $al = self::ALIGN[$ver]; $na = count($al);
        for ($i = 0; $i < $na; $i++) for ($j = 0; $j < $na; $j++) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $na - 1) || ($i === $na - 1 && $j === 0)) continue;
            for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $set($al[$i] + $dx, $al[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
        }
        $drawFormat = static function (int $mask) use ($set, $size): void {
            $data = (1 << 3) | $mask; // level L = 01
            $rem = $data;
            for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
            $bits = (($data << 10) | $rem) ^ 0x5412;
            $bit = static fn(int $i): bool => (($bits >> $i) & 1) !== 0;
            for ($i = 0; $i <= 5; $i++) $set(8, $i, $bit($i));
            $set(8, 7, $bit(6)); $set(8, 8, $bit(7)); $set(7, 8, $bit(8));
            for ($i = 9; $i < 15; $i++) $set(14 - $i, 8, $bit($i));
            for ($i = 0; $i < 8; $i++) $set($size - 1 - $i, 8, $bit($i));
            for ($i = 8; $i < 15; $i++) $set(8, $size - 15 + $i, $bit($i));
            $set(8, $size - 8, true);
        };
        $drawFormat(0);
        if ($ver >= 7) {
            $rem = $ver;
            for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            $bits = ($ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $b = (($bits >> $i) & 1) !== 0; $a = $size - 11 + $i % 3; $c = intdiv($i, 3);
                $set($a, $c, $b); $set($c, $a, $b);
            }
        }

        // zig-zag data placement
        $i = 0; $total = count($final) * 8;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) $right = 5;
            for ($vert = 0; $vert < $size; $vert++) for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $y = ((($right + 1) & 2) === 0) ? $size - 1 - $vert : $vert;
                if (!$fn[$y][$x] && $i < $total) { $m[$y][$x] = (($final[$i >> 3] >> (7 - ($i & 7))) & 1) !== 0; $i++; }
            }
        }

        // choose the mask with the lowest penalty
        $best = null; $bestScore = PHP_INT_MAX; $base = $m;
        for ($mask = 0; $mask < 8; $mask++) {
            $m = $base;
            for ($y = 0; $y < $size; $y++) for ($x = 0; $x < $size; $x++) {
                if ($fn[$y][$x]) continue;
                $inv = match ($mask) {
                    0 => ($x + $y) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0, 3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, 5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0, 7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($inv) $m[$y][$x] = !$m[$y][$x];
            }
            $drawFormat($mask);
            $score = self::penalty($m, $size);
            if ($score < $bestScore) { $bestScore = $score; $best = $m; }
        }
        return $best;
    }

    private static function penalty(array $m, int $n): int
    {
        $p = 0; $dark = 0;
        for ($y = 0; $y < $n; $y++) {
            $runH = 1; $runV = 1;
            for ($x = 0; $x < $n; $x++) {
                if ($m[$y][$x]) $dark++;
                if ($x > 0) {
                    if ($m[$y][$x] === $m[$y][$x - 1]) { $runH++; if ($runH === 5) $p += 3; elseif ($runH > 5) $p++; } else $runH = 1;
                    if ($m[$x][$y] === $m[$x - 1][$y]) { $runV++; if ($runV === 5) $p += 3; elseif ($runV > 5) $p++; } else $runV = 1;
                    if ($y > 0 && $m[$y][$x] === $m[$y][$x - 1] && $m[$y][$x] === $m[$y - 1][$x] && $m[$y][$x] === $m[$y - 1][$x - 1]) $p += 3;
                }
            }
        }
        return $p + intdiv(abs($dark * 20 - $n * $n * 10), $n * $n) * 10;
    }

    private static function mul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) { $z = ($z << 1) ^ (($z >> 7) * 0x11D); $z ^= (($y >> $i) & 1) * $x; }
        return $z;
    }

    private static function rsDivisor(int $deg): array
    {
        $r = array_fill(0, $deg, 0); $r[$deg - 1] = 1; $root = 1;
        for ($i = 0; $i < $deg; $i++) {
            for ($j = 0; $j < $deg; $j++) { $r[$j] = self::mul($r[$j], $root); if ($j + 1 < $deg) $r[$j] ^= $r[$j + 1]; }
            $root = self::mul($root, 2);
        }
        return $r;
    }

    private static function rsRemainder(array $data, array $div): array
    {
        $r = array_fill(0, count($div), 0);
        foreach ($data as $b) {
            $f = $b ^ array_shift($r); $r[] = 0;
            foreach ($div as $i => $c) $r[$i] ^= self::mul($c, $f);
        }
        return $r;
    }

    /** Pipe-coded lines: dark-on-light with a 2-module quiet zone, two module rows per text row. */
    public static function lines(string $data, string $indent = '  '): array
    {
        $m = self::encode($data); $n = count($m); $q = 2;
        $at = static fn(int $x, int $y): bool => $x >= 0 && $y >= 0 && $x < $n && $y < $n && $m[$y][$x];
        $out = [];
        for ($y = -$q; $y < $n + $q; $y += 2) {
            $row = '';
            for ($x = -$q; $x < $n + $q; $x++) {
                $t = $at($x, $y); $b = $at($x, $y + 1);
                $row .= $t ? ($b ? '█' : '▀') : ($b ? '▄' : ' ');
            }
            $out[] = $indent . '|00|23' . $row . '|16|07';
        }
        return $out;
    }
}
