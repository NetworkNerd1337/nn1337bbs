<?php
declare(strict_types=1);
namespace NN;

/** RFC 6238 TOTP (SHA-1, 6 digits, 30 s) + RFC 4648 base32. */
final class Totp
{
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string { return self::b32encode(random_bytes(20)); }

    public static function b32encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 5) as $chunk) $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    public static function b32decode(string $s): string
    {
        $bits = '';
        foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) {
            $bits .= str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $chunk) if (strlen($chunk) === 8) $out .= chr(bindec($chunk));
        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $h = hash_hmac('sha1', pack('J', $step), self::b32decode($secret), true);
        $o = ord($h[19]) & 0x0f;
        $n = (unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000;
        return str_pad((string)$n, 6, '0', STR_PAD_LEFT);
    }

    /** Returns the matching time-step (to store, so a code can't be replayed) or 0. Accepts +/- one step of clock drift. */
    public static function verify(string $secret, string $code, int $lastStep = 0, ?int $now = null): int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) return 0;
        $cur = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1] as $d) {
            $step = $cur + $d;
            if ($step > $lastStep && hash_equals(self::code($secret, $step), $code)) return $step;
        }
        return 0;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
    }
}
