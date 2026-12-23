<?php
declare(strict_types=1);
namespace NN;

/** AES-256-GCM for secrets at rest (TOTP seeds). Key comes from config, never from the database. */
final class Crypto
{
    public static function key(array $cfg): string
    {
        $k = base64_decode((string)($cfg['app_key'] ?? ''), true);
        if ($k === false || strlen($k) !== 32) throw new \RuntimeException('config app_key must be 32 random bytes, base64-encoded');
        return $k;
    }

    public static function seal(string $plain, string $key): string
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $ct);
    }

    public static function open(string $sealed, string $key): ?string
    {
        $b = base64_decode($sealed, true);
        if ($b === false || strlen($b) < 29) return null;
        $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
        return $p === false ? null : $p;
    }
}
