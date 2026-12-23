<?php
declare(strict_types=1);
namespace NN;

/**
 * BBS "pipe codes" -> ANSI.  |00-|15 foreground (CGA order), |16-|23 background, |CL clear screen, || literal pipe.
 * Everything the server sends is UTF-8; CP437 glyphs are written as their Unicode equivalents.
 */
final class Ansi
{
    private const CGA = [0, 4, 2, 6, 1, 5, 3, 7]; // CGA colour index -> ANSI colour digit

    public static function pipe(string $s): string
    {
        return preg_replace_callback('/\|\||\|(\d\d|CL)/', static function (array $m): string {
            if ($m[0] === '||') return '|';
            if ($m[1] === 'CL') return "\x1b[0m\x1b[2J\x1b[H";
            $n = (int)$m[1];
            if ($n < 8) return "\x1b[22;3" . self::CGA[$n] . 'm';
            if ($n < 16) return "\x1b[1;3" . self::CGA[$n - 8] . 'm';
            if ($n < 24) return "\x1b[4" . self::CGA[$n - 16] . 'm';
            return '';
        }, $s);
    }

    /** Make untrusted text safe to embed in a pipe-coded string: no control chars, no live pipe codes. */
    public static function esc(string $s): string
    {
        if (!mb_check_encoding($s, 'UTF-8')) $s = mb_convert_encoding($s, 'UTF-8', 'CP437');
        $s = preg_replace('/[\x00-\x1f\x7f]|\xc2[\x80-\x9f]|\xe2\x80[\xa8-\xae]/', '', $s) ?? '';
        return str_replace('|', '||', $s);
    }

    public static function strip(string $s): string { return preg_replace('/\|\||\|(\d\d|CL)/', '', $s) === null ? $s : preg_replace_callback('/\|\||\|(\d\d|CL)/', static fn($m) => $m[0] === '||' ? '|' : '', $s); }
    public static function vlen(string $s): int { return mb_strlen(self::strip($s)); }
    public static function pad(string $s, int $n): string { return $s . str_repeat(' ', max(0, $n - self::vlen($s))); }
    public static function lpad(string $s, int $n): string { return str_repeat(' ', max(0, $n - self::vlen($s))) . $s; }
    public static function center(string $s, int $w = 79): string { return str_repeat(' ', max(0, intdiv($w - self::vlen($s), 2))) . $s; }

    /** Client-side pause (ms). Sent as an APC string, which real terminals ignore. */
    public static function delay(int $ms): string { return "\x1b_D" . max(0, min(5000, $ms)) . "\x1b\\"; }
    /** Client-side effect (web terminal only): flash:<colour 0-15> or shake. */
    public static function fx(string $name): string { return "\x1b_F" . preg_replace('/[^a-z0-9:]/', '', $name) . "\x1b\\"; }

    /** Word-wrap plain text to $w columns. */
    public static function wrap(string $s, int $w = 78): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $s) as $line) {
            if ($line === '') { $out[] = ''; continue; }
            foreach (explode("\n", wordwrap($line, $w, "\n", true)) as $l) $out[] = $l;
        }
        return $out;
    }

    /** Convert an art file (pipe codes, or a real .ANS with CP437 bytes + SGR escapes) to output text. */
    public static function art(string $raw): string
    {
        if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'CP437');
        $raw = str_replace(["\x1a", "\r\n", "\r"], ['', "\n", "\n"], $raw);
        return str_replace("\n", "\r\n", self::pipe($raw));
    }
}
