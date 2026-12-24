<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;
use NN\Crypto;
use NN\Qr;
use NN\Totp;

/** Logon, new-user registration, mandatory TOTP enrolment, forced password change, logoff. */
final class Login extends Screen
{
    /**
     * Failed-logon limits per 15 minutes. A wrong password counts against handle+address, so a stranger cannot
     * lock a caller out of their own account just by guessing at it; the address-wide and handle-wide limits
     * are only backstops against guessing from many accounts or many addresses. A wrong second factor means
     * the password is already known, so that limit is per handle whatever the address.
     */
    private const LIMITS = ['p' => 8, 'm' => 8, 'i' => 40, 'h' => 60];
    private const MAX_REG_PER_HOUR = 10;                // new accounts per address
    private const MAX_PASS_BYTES = 72;                  // bcrypt ignores everything after this
    private const RESERVED = ['new', 'all', 'guest', 'sysop', 'admin', 'root', 'system', 'administrator', 'operator', 'staff', 'moderator'];

    public function s_start(?string $in): void
    {
        $a = $this->a; $a->S['d'] = []; $a->S['doing'] = 'Logging on';
        $a->art('welcome');
        $a->ln();
        $a->ln('|03 You are connected to node |11' . $a->node . '|03.  Type |15NEW|03 to register as a new caller.');
        $a->ln();
        $this->askHandle();
    }
    private function askHandle(): void
    {
        $this->a->w('|11 Enter your handle|14: |07');
        $this->a->ask('handle', 'line', ['max' => 20]);
    }

    public function s_handle(?string $in): void
    {
        $a = $this->a; $h = trim((string)$in);
        if ($h === '' || mb_strlen($h) > 20) { $this->askHandle(); return; }
        if (strtolower($h) === 'new') { $a->go('Login', 'new'); return; }
        $d = &$this->d(); $d['h'] = $h;
        $a->w('|11 Password|14: |07');
        $a->ask('pass', 'pass', ['max' => 128]);
    }

    /** @return array<string,string> limit kind => login_attempts key */
    private function keys(string $h): array
    {
        $h = mb_substr(mb_strtolower($h), 0, 20); $ip = substr($this->a->ip, 0, 45);
        return ['p' => "p:$h|$ip", 'm' => "m:$h", 'i' => "i:$ip", 'h' => "h:$h"];
    }
    /** @param string $stage 'p' while checking the password, 'm' while checking the second factor */
    private function throttled(string $h, string $stage): bool
    {
        $a = $this->a; $since = $a->now - 900; $keys = $this->keys($h);
        foreach ($stage === 'm' ? ['m', 'i'] : ['p', 'i', 'h'] as $k) {
            if ((int)$a->db->val('SELECT COUNT(*) FROM login_attempts WHERE akey=? AND at>=?', [$keys[$k], $since]) >= self::LIMITS[$k]) return true;
        }
        return false;
    }
    private function fail(string $h, string $msg, string $stage): void
    {
        $a = $this->a; $d = &$this->d(); $keys = $this->keys($h);
        foreach ($stage === 'm' ? ['m', 'i'] : ['p', 'i', 'h'] as $k) $a->db->insert('login_attempts', ['akey' => $keys[$k], 'at' => $a->now]);
        $d['tries'] = ($d['tries'] ?? 0) + 1;
        $a->ln(); $a->ln(' |12' . $msg . '|07'); $a->ln();
        if ($d['tries'] >= 3) { $a->ln(' |04Too many attempts. Disconnecting.|07'); $a->go('Login', 'bye'); return; }
        $tries = $d['tries']; $a->S['d'] = ['tries' => $tries];
        $this->askHandle();
    }

    public function s_pass(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $h = (string)($d['h'] ?? '');
        if ($this->throttled($h, 'p')) { $a->ln(); $a->ln(' |12Too many failed logons. Try again in 15 minutes.|07'); $a->go('Login', 'bye'); return; }
        $u = $a->db->one('SELECT * FROM users WHERE handle_lc=?', [mb_strtolower($h)]);
        // Always run one hash verification so timing doesn't reveal whether the handle exists.
        $ok = password_verify((string)$in, $u['pass_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        if (!$u || !$ok || (int)$u['locked']) { $this->fail($h, 'Invalid handle or password.', 'p'); return; }
        $d['uid'] = (int)$u['id'];
        if ((int)$u['totp_enabled']) {
            $a->w('|11 Authenticator code |03(or a backup code)|14: |07');
            $a->ask('code', 'line', ['max' => 12]);
        } else {
            $a->ln(); $a->ln(' |14This account has no authenticator yet. Two-factor logon is required here.|07');
            $d['handle'] = $u['handle'];
            $this->beginEnroll();
        }
    }

    public function s_code(?string $in): void
    {
        $a = $this->a; $d = &$this->d();
        $u = $a->db->one('SELECT * FROM users WHERE id=?', [(int)($d['uid'] ?? 0)]);
        if (!$u) { $a->go('Login', 'bye'); return; }
        if ($this->throttled($u['handle'], 'm')) { $a->ln(); $a->ln(' |12Too many failed logons. Try again in 15 minutes.|07'); $a->go('Login', 'bye'); return; }
        $key = Crypto::key($a->cfg); $code = trim((string)$in); $ok = false;
        $secret = Crypto::open($u['totp_secret'], $key);
        if ($secret !== null && ($step = Totp::verify($secret, $code, (int)$u['totp_last_step'], $a->now))) {
            $a->db->update('users', ['totp_last_step' => $step], 'id=?', [(int)$u['id']]);
            $ok = true;
        } elseif (preg_match('/^[A-Za-z0-9]{4}-?[A-Za-z0-9]{4}$/', $code)) {
            $hash = self::backupHash($code, $key);
            $row = $a->db->one('SELECT id FROM backup_codes WHERE user_id=? AND code_hash=? AND used_at=0', [(int)$u['id'], $hash]);
            if ($row) {
                $a->db->update('backup_codes', ['used_at' => $a->now], 'id=?', [(int)$row['id']]);
                $left = (int)$a->db->val('SELECT COUNT(*) FROM backup_codes WHERE user_id=? AND used_at=0', [(int)$u['id']]);
                $a->ln(); $a->ln(" |14Backup code accepted. You have |15$left|14 left. Generate new ones under Your Settings.|07");
                $ok = true;
            }
        }
        if (!$ok) { $this->fail($u['handle'], 'Invalid authentication code.', 'm'); return; }
        $this->finish($u);
    }

    public static function backupHash(string $code, string $key): string
    {
        return hash_hmac('sha256', strtoupper(str_replace('-', '', $code)), $key);
    }
    /** @return string[] ten fresh codes; only their keyed hashes are stored */
    public static function newBackupCodes(\NN\Db $db, int $uid, string $key): array
    {
        $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $db->q('DELETE FROM backup_codes WHERE user_id=?', [$uid]);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $c = '';
            for ($j = 0; $j < 8; $j++) $c .= $alpha[random_int(0, 31)];
            $codes[] = substr($c, 0, 4) . '-' . substr($c, 4);
            $db->insert('backup_codes', ['user_id' => $uid, 'code_hash' => self::backupHash($c, $key)]);
        }
        return $codes;
    }

    // ------------------------------------------------------------ new caller
    public function s_new(?string $in): void
    {
        $a = $this->a; $a->S['d'] = ['new' => 1];
        if ($this->regCount() >= self::MAX_REG_PER_HOUR) { $a->ln(); $a->ln(' |12Too many new accounts from your address. Try again in an hour.|07'); $a->go('Login', 'bye'); return; }
        $a->header('New Caller Registration');
        $a->ln();
        foreach ([
            '|07 Welcome! A few house rules before you get an account:',
            '',
            '|03  1. |07Be excellent to each other. No harassment, no spam.',
            '|03  2. |07One account per caller.',
            '|03  3. |07This board requires |15two-factor authentication|07. You will need an',
            '|07     authenticator app (Aegis, Google Authenticator, Authy, 1Password...).',
            '|03  4. |07The sysop can read everything except your password.',
            '',
        ] as $l) $a->ln($l);
        $a->w('|11 Pick a handle |03(2-20 chars, blank to abort)|14: |07');
        $a->ask('nh', 'line', ['max' => 20]);
    }
    private function regCount(): int
    {
        return (int)$this->a->db->val('SELECT COUNT(*) FROM login_attempts WHERE akey=? AND at>=?', ['r:' . substr($this->a->ip, 0, 45), $this->a->now - 3600]);
    }
    /** Handles that would read as staff: a reserved word or the sysop's handle once punctuation and spacing are ignored. */
    private function looksOfficial(string $h): bool
    {
        $n = static fn(string $s): string => (string)preg_replace('/[^a-z0-9]/', '', strtr(strtolower($s), '01i3457', 'olleast'));
        return in_array($n($h), array_map($n, array_merge(self::RESERVED, [(string)$this->a->cfg['sysop']])), true);
    }
    public function s_nh(?string $in): void
    {
        $a = $this->a; $h = trim(preg_replace('/\s+/', ' ', (string)$in));
        if ($h === '') { $a->go('Login', 'start'); return; }
        $err = null;
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.\-]{1,19}$/', $h)) $err = 'Handles are 2-20 characters: letters, digits, space, _ . -';
        elseif ($this->looksOfficial($h)) $err = 'That handle is reserved.';
        elseif ($a->db->val('SELECT 1 FROM users WHERE handle_lc=?', [strtolower($h)])) $err = 'That handle is already taken.';
        if ($err) { $a->ln(" |12$err|07"); $a->w('|11 Pick a handle|14: |07'); $a->ask('nh', 'line', ['max' => 20]); return; }
        $d = &$this->d(); $d['handle'] = $h;
        $a->w('|11 E-mail address|14: |07'); $a->ask('ne', 'line', ['max' => 120]);
    }
    public function s_ne(?string $in): void
    {
        $a = $this->a; $e = trim((string)$in);
        if (strlen($e) > 120 || !filter_var($e, FILTER_VALIDATE_EMAIL)) { $a->ln(' |12That does not look like an e-mail address.|07'); $a->w('|11 E-mail address|14: |07'); $a->ask('ne', 'line', ['max' => 120]); return; }
        $d = &$this->d(); $d['email'] = $e;
        $a->w('|11 Calling from |03(City, State)|14: |07'); $a->ask('nl', 'line', ['max' => 40]);
    }
    public function s_nl(?string $in): void
    {
        $d = &$this->d(); $d['loc'] = mb_substr(trim((string)$in), 0, 40);
        $this->askNewPass();
    }
    private function askNewPass(): void
    {
        $this->a->w('|11 Choose a password |03(10+ characters)|14: |07');
        $this->a->ask('np', 'pass', ['max' => 128]);
    }
    public function s_np(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $p = (string)$in;
        if (mb_strlen($p) < 10 || strlen($p) > self::MAX_PASS_BYTES || strcasecmp($p, (string)($d['handle'] ?? '')) === 0) { $a->ln(' |12Passwords must be 10 to ' . self::MAX_PASS_BYTES . ' characters and not your handle.|07'); $this->askNewPass(); return; }
        if (!empty($d['forced']) && $a->user && password_verify($p, (string)$a->user['pass_hash'])) { $a->ln(' |12Choose a password that is different from the temporary one.|07'); $this->askNewPass(); return; }
        $d['ph'] = password_hash($p, PASSWORD_DEFAULT);
        $a->w('|11 Type it again to verify|14: |07'); $a->ask('np2', 'pass', ['max' => 128]);
    }
    public function s_np2(?string $in): void
    {
        $a = $this->a; $d = &$this->d();
        if (!password_verify((string)$in, (string)($d['ph'] ?? ''))) { $a->ln(' |12Passwords did not match.|07'); unset($d['ph']); $this->askNewPass(); return; }
        if (!empty($d['forced'])) {                      // forced change for an existing account
            if (!$a->user) { $a->go('Login', 'start'); return; }
            $a->db->update('users', ['pass_hash' => $d['ph'], 'must_change_pass' => 0], 'id=?', [(int)$a->user['id']]);
            $a->dropOtherSessions((int)$a->user['id']);
            $a->ln(' |10Password changed.|07'); $a->S['d'] = [];
            $a->go('Login', 'logon'); return;
        }
        $this->beginEnroll();
    }

    // ------------------------------------------------------------ MFA enrol
    private function beginEnroll(): void
    {
        $a = $this->a; $d = &$this->d();
        $secret = Totp::newSecret();
        $d['sec'] = Crypto::seal($secret, Crypto::key($a->cfg));
        $a->cls();
        $a->ln('|14 Two-Factor Authentication Setup |08- |07scan with your authenticator app, or type the key:');
        foreach (Qr::lines(Totp::uri($secret, (string)$d['handle'], (string)$a->cfg['name'])) as $l) $a->ln($l);
        $a->ln('|03 Key: |15' . trim(chunk_split($secret, 4, ' ')) . '  |08(time-based, SHA-1, 6 digits)');
        $this->askEnrollCode();
    }
    private function askEnrollCode(): void
    {
        $this->a->w('|11 Enter the 6-digit code from the app |03(blank to abort)|14: |07');
        $this->a->ask('ecode', 'line', ['max' => 8]);
    }
    public function s_ecode(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $key = Crypto::key($a->cfg);
        if (trim((string)$in) === '') { $a->ln(' |12Aborted.|07'); $a->go('Login', 'bye'); return; }
        $secret = Crypto::open((string)($d['sec'] ?? ''), $key);
        $step = $secret === null ? 0 : Totp::verify($secret, (string)$in, 0, $a->now);
        if (!$step) {
            $d['etries'] = ($d['etries'] ?? 0) + 1;
            if ($d['etries'] >= 5) { $a->ln(' |12Too many wrong codes.|07'); $a->go('Login', 'bye'); return; }
            $a->ln(' |12That code is not right. Check the clock on your phone and try again.|07'); $this->askEnrollCode(); return;
        }
        $mfa = ['totp_secret' => $d['sec'], 'totp_enabled' => 1, 'totp_last_step' => $step];
        if (!empty($d['new'])) {
            if ($a->db->val('SELECT 1 FROM users WHERE handle_lc=?', [strtolower($d['handle'])])) { $a->ln(' |12That handle was just taken. Start over.|07'); $a->go('Login', 'bye'); return; }
            if ($this->regCount() >= self::MAX_REG_PER_HOUR) { $a->ln(' |12Too many new accounts from your address. Try again in an hour.|07'); $a->go('Login', 'bye'); return; }
            $uid = $a->db->insert('users', $mfa + ['handle' => $d['handle'], 'handle_lc' => strtolower($d['handle']), 'email' => $d['email'],
                'location' => $d['loc'], 'pass_hash' => $d['ph'], 'level' => 10, 'created_at' => $a->now]);
            $a->db->insert('login_attempts', ['akey' => 'r:' . substr($a->ip, 0, 45), 'at' => $a->now]);
        } else {
            $uid = (int)$d['uid'];
            $a->db->update('users', $mfa, 'id=?', [$uid]);
        }
        $codes = self::newBackupCodes($a->db, $uid, $key);
        $a->header('Backup Codes');
        $a->ln('|10 Authenticator verified.|07');
        $a->ln();
        $a->ln('|07 Each of these codes works |15once|07 in place of an authenticator code.');
        $a->ln('|14 Write them down now - they are never shown again.|07');
        $a->ln();
        foreach (array_chunk($codes, 5) as $row) $a->ln('     |15' . implode('   ', $row));
        $a->ln();
        $a->S['d'] = ['uid' => $uid];
        $a->w('|08[|07Press any key once you have saved them|08]|07 ');
        $a->ask('enrolled', 'pause');
    }
    public function s_enrolled(?string $in): void
    {
        $u = $this->a->db->one('SELECT * FROM users WHERE id=?', [(int)($this->d()['uid'] ?? 0)]);
        if (!$u) { $this->a->go('Login', 'start'); return; }
        $this->finish($u);
    }

    // ---------------------------------------------------------------- logon
    private function finish(array $u): void
    {
        $a = $this->a;
        $a->user = $u; $a->rotate();
        $a->dropOtherSessions((int)$u['id']);          // one node per caller, as on a real board
        $a->startClock(); $a->S['prev_on'] = (int)$u['last_on']; $a->S['stack'] = [];
        $a->db->q('UPDATE users SET calls=calls+1, last_on=? WHERE id=?', [$a->now, (int)$u['id']]);
        $a->db->insert('callers', ['user_id' => (int)$u['id'], 'handle' => $u['handle'], 'location' => $u['location'], 'node' => $a->node, 'at' => $a->now]);
        $keys = $this->keys($u['handle']);
        $a->db->q('DELETE FROM login_attempts WHERE akey=? OR akey=?', [$keys['p'], $keys['m']]);
        if ((int)$u['must_change_pass']) { $a->go('Login', 'forced'); return; }
        $a->S['d'] = [];
        if ($a->minutesLeft() <= 0) {
            $a->ln(); $a->ln(' |12You have used all ' . (int)$a->cfg['call_minutes'] . ' minutes of your time for today. The clock resets at midnight UTC.|07');
            $a->go('Login', 'bye'); return;
        }
        $a->go('Login', 'logon');
    }

    /** Forced password change. App::handle() sends a caller back here until it is done. */
    public function s_forced(?string $in): void
    {
        $a = $this->a;
        if (!$a->user) { $a->go('Login', 'start'); return; }
        $a->ln(); $a->ln(' |14You must choose a new password before continuing.|07');
        $a->S['d'] = ['forced' => 1, 'handle' => $a->user['handle']];
        $this->askNewPass();
    }

    public function s_logon(?string $in): void
    {
        $a = $this->a; $a->reloadUser(); $u = $a->user; $prev = (int)($a->S['prev_on'] ?? 0);
        $a->cls();
        $a->ln('|09 ═══════════════════════════════════════════════════════════════════════════');
        $a->ln('|11  Welcome, |15' . $this->e($u['handle']) . '|11!  You are caller |15#' . (int)$a->db->val('SELECT COUNT(*) FROM callers') . '|11 on node |15' . $a->node . '|11.');
        $a->ln('|03  Last on: |07' . ($prev ? $a->date($prev) . ' UTC' : 'first call') . '   |03Calls: |07' . $u['calls'] . '   |03Security level: |07' . $u['level'] . '   |03Time: |07' . $a->minutesLeft() . ' min');
        $mail = (int)$a->db->val('SELECT COUNT(*) FROM messages m JOIN conferences c ON c.id=m.conf_id WHERE c.is_mail=1 AND m.to_id=? AND m.created_at>?', [(int)$u['id'], $prev]);
        if ($mail) $a->ln("|14  You have $mail new piece(s) of private mail waiting.");
        $a->ln('|09 ═══════════════════════════════════════════════════════════════════════════|07');
        $news = $a->db->all('SELECT * FROM news WHERE created_at>? ORDER BY id DESC LIMIT 5', [$prev]);
        if (!$news) { $a->ln(); $a->pause('Main', 'start'); return; }
        $lines = ['', '|14  ░▒▓ |15News since your last call |14▓▒░', ''];
        foreach (array_reverse($news) as $n) foreach (News::render($a, $n) as $l) $lines[] = $l;
        $a->pager($lines, 'Main', 'start');
    }

    public function s_bye(?string $in): void
    {
        $a = $this->a;
        $a->art('goodbye');
        $a->user = null; $a->bye = true;
    }
}
