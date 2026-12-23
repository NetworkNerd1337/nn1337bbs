<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Crypto;
use NN\Qr;
use NN\Totp;

final class Settings extends Screen
{
    private const MAX_FAILS = 8;       // wrong password / code answers here per 15 minutes, then the caller is logged off

    /** Count a failed re-authentication. Returns true (and logs the caller off) once there have been too many. */
    private function failed(): bool
    {
        $a = $this->a; $k = 's:' . (int)$a->user['id'];
        $a->db->insert('login_attempts', ['akey' => $k, 'at' => $a->now]);
        if ((int)$a->db->val('SELECT COUNT(*) FROM login_attempts WHERE akey=? AND at>=?', [$k, $a->now - 900]) < self::MAX_FAILS) return false;
        $a->ln(); $a->ln(' |12Too many failed attempts. Disconnecting.|07'); $a->go('Login', 'bye');
        return true;
    }
    private function blocked(): bool
    {
        $a = $this->a;
        if ((int)$a->db->val('SELECT COUNT(*) FROM login_attempts WHERE akey=? AND at>=?', ['s:' . (int)$a->user['id'], $a->now - 900]) < self::MAX_FAILS) return false;
        $a->ln(' |12Too many failed attempts. Try again in 15 minutes.|07'); $a->pause('Settings', 'start');
        return true;
    }

    public function s_start(?string $in): void
    {
        $a = $this->a; $a->reloadUser(); $u = $a->user; $a->S['d'] = [];
        $left = (int)$a->db->val('SELECT COUNT(*) FROM backup_codes WHERE user_id=? AND used_at=0', [(int)$u['id']]);
        $this->menu('Your Settings', ['P' => 'Change Password', 'A' => 'Re-key Authenticator App', 'B' => 'New Backup Codes', 'E' => 'Change E-mail', 'L' => 'Change Location', 'Q' => 'Quit to Main Menu'], 'Settings Command');
        $a->raw("\r\x1b[K");
        $a->ln('|03 Handle: |15' . $this->e($u['handle']) . '  |03E-mail: |07' . $this->e($u['email']) . '  |03From: |07' . $this->e($u['location']));
        $a->ln('|03 Two-factor: |10enabled|03   Unused backup codes: |15' . $left . '|07');
        $this->cmdPrompt('Settings Command', (int)$u['expert'] ? 'PABELQ' : '');
        $a->ask('cmd', 'key');
    }

    public function s_cmd(?string $in): void
    {
        $a = $this->a; $k = $this->key($in); $a->ln($this->e($k));
        $d = &$this->d();
        switch ($k) {
            case 'P': case 'A': case 'B':
                if ($this->blocked()) break;
                $d['op'] = $k;
                $a->w('|11 Current password|14: |07'); $a->ask('auth', 'pass', ['max' => 128]); break;
            case 'E': $a->w('|11 New e-mail address|14: |07'); $a->ask('email', 'line', ['max' => 120]); break;
            case 'L': $a->w('|11 Calling from|14: |07'); $a->ask('loc', 'line', ['max' => 40]); break;
            case 'Q': $a->go('Main', 'start'); break;
            default: $a->go('Settings', 'start');
        }
    }

    public function s_email(?string $in): void
    {
        $a = $this->a; $e = trim((string)$in);
        if (strlen($e) <= 120 && filter_var($e, FILTER_VALIDATE_EMAIL)) { $a->db->update('users', ['email' => $e], 'id=?', [(int)$a->user['id']]); $a->ln(' |10Saved.|07'); }
        else $a->ln(' |12Not changed.|07');
        $a->go('Settings', 'start');
    }
    public function s_loc(?string $in): void
    {
        $this->a->db->update('users', ['location' => mb_substr(trim((string)$in), 0, 40)], 'id=?', [(int)$this->a->user['id']]);
        $this->a->go('Settings', 'start');
    }

    /** Sensitive changes need the password again, then a fresh authenticator code. */
    public function s_auth(?string $in): void
    {
        $a = $this->a;
        if (!password_verify((string)$in, $a->user['pass_hash'])) { if ($this->failed()) return; $a->ln(' |12Wrong password.|07'); $a->pause('Settings', 'start'); return; }
        $a->w('|11 Authenticator code|14: |07'); $a->ask('auth2', 'line', ['max' => 8]);
    }
    public function s_auth2(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $key = Crypto::key($a->cfg); $u = $a->user;
        $secret = Crypto::open($u['totp_secret'], $key);
        $step = $secret === null ? 0 : Totp::verify($secret, (string)$in, (int)$u['totp_last_step'], $a->now);
        if (!$step) { if ($this->failed()) return; $a->ln(' |12Invalid code.|07'); $a->pause('Settings', 'start'); return; }
        $a->db->update('users', ['totp_last_step' => $step], 'id=?', [(int)$u['id']]);
        switch ($d['op'] ?? '') {
            case 'P': $a->w('|11 New password |03(10+ characters)|14: |07'); $a->ask('np', 'pass', ['max' => 128]); break;
            case 'B':
                $codes = Login::newBackupCodes($a->db, (int)$u['id'], $key);
                $a->ln(); $a->ln('|14 New backup codes (the old ones no longer work). Write them down now:|07'); $a->ln();
                foreach (array_chunk($codes, 5) as $row) $a->ln('     |15' . implode('   ', $row));
                $a->ln(); $a->pause('Settings', 'start'); break;
            case 'A':
                $new = Totp::newSecret(); $d['sec'] = Crypto::seal($new, $key);
                $a->cls();
                $a->ln('|14 Re-key Authenticator |08- |07scan the new code; the old entry stops working on confirm.');
                foreach (Qr::lines(Totp::uri($new, $u['handle'], (string)$a->cfg['name'])) as $l) $a->ln($l);
                $a->ln('|03 Key: |15' . trim(chunk_split($new, 4, ' ')));
                $a->w('|11 Code from the NEW entry |03(blank to cancel)|14: |07'); $a->ask('rekey', 'line', ['max' => 8]); break;
            default: $a->go('Settings', 'start');
        }
    }
    public function s_rekey(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $key = Crypto::key($a->cfg);
        $secret = Crypto::open((string)($d['sec'] ?? ''), $key);
        $step = ($secret === null || trim((string)$in) === '') ? 0 : Totp::verify($secret, (string)$in, 0, $a->now);
        if (!$step) { $a->ln(' |12Not changed - your existing authenticator still applies.|07'); $a->pause('Settings', 'start'); return; }
        $a->db->update('users', ['totp_secret' => $d['sec'], 'totp_last_step' => $step], 'id=?', [(int)$a->user['id']]);
        $a->dropOtherSessions((int)$a->user['id']);
        $a->ln(' |10Authenticator re-keyed.|07'); $a->pause('Settings', 'start');
    }
    public function s_np(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $p = (string)$in;
        if (mb_strlen($p) < 10 || strlen($p) > 72 || strcasecmp($p, $a->user['handle']) === 0) { $a->ln(' |12Passwords must be 10 to 72 characters and not your handle.|07'); $a->pause('Settings', 'start'); return; }
        $d['ph'] = password_hash($p, PASSWORD_DEFAULT);
        $a->w('|11 Again to verify|14: |07'); $a->ask('np2', 'pass', ['max' => 128]);
    }
    public function s_np2(?string $in): void
    {
        $a = $this->a; $d = &$this->d();
        if (password_verify((string)$in, (string)($d['ph'] ?? ''))) { $a->db->update('users', ['pass_hash' => $d['ph'], 'must_change_pass' => 0], 'id=?', [(int)$a->user['id']]); $a->dropOtherSessions((int)$a->user['id']); $a->ln(' |10Password changed.|07'); }
        else $a->ln(' |12Passwords did not match - not changed.|07');
        $a->pause('Settings', 'start');
    }
}
