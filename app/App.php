<?php
declare(strict_types=1);
namespace NN;

/**
 * One request = one turn of the conversation.
 *
 * A caller's whole position in the BBS lives in the session row as $S:
 *   mod/step  - which Screen class and s_<step> method receives the NEXT input
 *   d         - scratch data for the current screen
 *   stack     - return addresses for call()/ret()
 * A step either ask()s (stop and wait for input) or go()es (chain straight into another step).
 */
final class App
{
    public const IDLE = 900;          // seconds before an idle session is dropped ("carrier lost")
    public const SYSOP = 255;
    public const MAX_ANON_PER_IP = 40;   // sessions that have not logged on yet, per address

    public int $now;
    public ?array $user = null;
    public array $S = [];
    public int $node = 1;
    public string $out = '';
    public ?array $prompt = null;
    public ?array $download = null;
    public bool $bye = false;
    public ?string $newToken = null;
    public ?array $upload = null;
    public string $ip = '';
    private ?string $sid = null;
    /** @var resource|null held until the request ends so one caller's turns never overlap */
    private $lock = null;
    private bool $chain = false;

    public function __construct(public array $cfg, public Db $db) { $this->now = time(); }

    // ---------------------------------------------------------------- output
    public function w(string $s): void { $this->out .= Ansi::pipe($s); }
    public function ln(string $s = ''): void { $this->out .= Ansi::pipe($s) . "\r\n"; }
    public function raw(string $s): void { $this->out .= $s; }
    public function cls(): void { $this->out .= "\x1b[0m\x1b[2J\x1b[H"; }
    public function art(string $name): void
    {
        $f = __DIR__ . "/art/$name.ans";
        if (is_file($f)) $this->out .= Ansi::art(file_get_contents($f));
    }
    /** TriBBS-style boxed header. */
    public function header(string $title): void
    {
        $this->cls();
        $t = ' ' . $title . ' ';
        $this->ln('|09╔' . str_repeat('═', 77) . '╗');
        $this->ln('|09║|11' . Ansi::pad(Ansi::center('|15' . $t . '|11', 77), 77) . '|09║');
        $this->ln('|09╚' . str_repeat('═', 77) . '╝|07');
    }

    // ------------------------------------------------------------ navigation
    public function ask(string $step, string $mode = 'key', array $opts = []): void
    {
        $this->S['step'] = $step;
        $this->prompt = ['mode' => $mode] + $opts;
    }
    public function go(string $mod, string $step = 'start', ?array $d = null): void
    {
        $this->S['mod'] = $mod; $this->S['step'] = $step;
        if ($d !== null) $this->S['d'] = $d;
        $this->chain = true;
    }
    public function call(string $mod, string $step, string $retStep, array $d = []): void
    {
        $this->S['stack'][] = [$this->S['mod'], $retStep, $this->S['d'] ?? []];
        if (count($this->S['stack']) > 20) array_shift($this->S['stack']);
        $this->go($mod, $step, $d);
    }
    public function ret(): void
    {
        $f = array_pop($this->S['stack']);
        if ($f) $this->go($f[0], $f[1], $f[2]); else $this->go('Main', 'start', []);
    }
    /** Show lines a screenful at a time, then continue at $mod::$step. */
    public function pager(array $lines, string $mod, string $step): void
    {
        $this->S['pg'] = ['l' => $lines, 'p' => 0, 'ret' => [$mod, $step], 'ns' => false];
        $this->S['pgd'] = $this->S['d'] ?? [];
        $this->go('Pager', 'more');
    }
    /** "Press any key", then continue at $mod::$step. */
    public function pause(string $mod, string $step): void
    {
        $this->S['pg'] = ['l' => [], 'p' => 0, 'ret' => [$mod, $step], 'ns' => true];
        $this->S['pgd'] = $this->S['d'] ?? [];
        $this->go('Pager', 'more');
    }

    // ------------------------------------------------------------------ misc
    public function isSysop(): bool { return $this->user !== null && (int)$this->user['level'] >= self::SYSOP; }
    public function level(): int { return (int)($this->user['level'] ?? 0); }
    /**
     * The time limit is a daily allowance (UTC days), not a per-call one: logging off and on again does not
     * refill it. users.time_used holds the seconds used on users.time_day; $S['used0'] is what had been used
     * when this call began.
     */
    public function secondsUsed(): int
    {
        return (int)($this->S['used0'] ?? 0) + max(0, $this->now - (int)($this->S['login_at'] ?? $this->now));
    }
    public function minutesLeft(): int
    {
        if ($this->isSysop()) return 999;
        return max(0, intdiv((int)$this->cfg['call_minutes'] * 60 - $this->secondsUsed() + 59, 60));
    }
    /** Start (or, at midnight UTC, restart) the caller's clock for this call. */
    public function startClock(): void
    {
        $day = intdiv($this->now, 86400);
        $this->S['used0'] = $this->user && (int)($this->user['time_day'] ?? 0) === $day ? (int)$this->user['time_used'] : 0;
        $this->S['login_at'] = $this->now; $this->S['time_day'] = $day;
    }
    /**
     * A caller-wide allowance for things that write (posting, one-liners): at most $max per $window seconds
     * (up to an hour: older rows are purged). Counts the action when it is allowed. The sysop is exempt.
     */
    public function allow(string $kind, int $max, int $window, bool $count = true): bool
    {
        if (!$this->user || $this->isSysop()) return true;
        $key = 'w:' . $kind . ':' . (int)$this->user['id'];
        if ((int)$this->db->val('SELECT COUNT(*) FROM login_attempts WHERE akey=? AND at>=?', [$key, $this->now - $window]) >= $max) return false;
        if ($count) $this->db->insert('login_attempts', ['akey' => $key, 'at' => $this->now]);
        return true;
    }
    /**
     * The key address-based limits use. An IPv6 caller usually controls a whole /64, so the limits apply to
     * that network and not to one of its 2^64 addresses.
     */
    public static function netKey(string $ip): string
    {
        if (!str_contains($ip, ':')) return substr($ip, 0, 45);
        $bin = @inet_pton($ip);
        if ($bin === false || strlen($bin) !== 16) return substr($ip, 0, 45);
        if (str_starts_with($bin, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) return (string)inet_ntop(substr($bin, 12));   // IPv4-mapped
        return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
    }
    public function date(int $ts, string $fmt = 'm-d-y H:i'): string { return gmdate($fmt, $ts); }
    public function storage(string $sub = ''): string
    {
        $d = rtrim($this->cfg['storage'], '/') . ($sub ? "/$sub" : '');
        if (!is_dir($d)) @mkdir($d, 0700, true);
        return $d;
    }
    public function reloadUser(): void
    {
        if ($this->user) $this->user = $this->db->one('SELECT * FROM users WHERE id=?', [(int)$this->user['id']]);
    }
    /** New session token after any privilege change (login/logout). */
    public function rotate(): void
    {
        $tok = bin2hex(random_bytes(32));
        $new = hash('sha256', $tok);
        $this->db->q('UPDATE sessions SET id=? WHERE id=?', [$new, $this->sid]);
        $this->sid = $new; $this->newToken = $tok;
    }
    /** End every other session of a user: at logon (one node per caller) and after a credential change. */
    public function dropOtherSessions(int $uid): void
    {
        $this->db->q('DELETE FROM sessions WHERE user_id=? AND id<>?', [$uid, (string)$this->sid]);
    }
    /**
     * Serialise the turns of one caller. Two overlapping requests would both start from the same saved
     * state and the later save would silently undo the earlier one (or apply a door action twice).
     */
    private function lockUser(int $uid): void
    {
        if ($this->lock !== null) return;
        $h = @fopen($this->storage('tmp') . '/u' . $uid . '.lock', 'c');
        if ($h && flock($h, LOCK_EX)) $this->lock = $h;
    }

    // --------------------------------------------------------------- request
    /** @param array $req token?, input?, hello?, upload?[name,tmp,size], ip? */
    public function handle(array $req): array
    {
        $this->ip = self::netKey((string)($req['ip'] ?? ''));
        $this->upload = $req['upload'] ?? null;
        if (random_int(1, 25) === 1) {
            $this->db->q('DELETE FROM sessions WHERE last_active < ?', [$this->now - self::IDLE]);
            $this->db->q('DELETE FROM login_attempts WHERE at < ?', [$this->now - 3600]);
        }
        $input = isset($req['input']) ? (string)$req['input'] : null;
        if ($input !== null) $input = mb_substr((string)preg_replace('/[\x00-\x1f\x7f]|\xc2[\x80-\x9f]/', '', mb_scrub($input)), 0, 500);

        $row = null;
        $tok = (string)($req['token'] ?? '');
        if (preg_match('/^[0-9a-f]{64}$/', $tok)) {
            $q = 'SELECT * FROM sessions WHERE id=? AND last_active>=?';
            $row = $this->db->one($q, [hash('sha256', $tok), $this->now - self::IDLE]);
            if ($row && (int)$row['user_id'] > 0) {          // re-read under the lock: an overlapping turn may have just saved
                $this->lockUser((int)$row['user_id']);
                $row = $this->db->one($q, [hash('sha256', $tok), $this->now - self::IDLE]);
            }
        }
        $fresh = $row === null;
        if ($fresh && (int)$this->db->val('SELECT COUNT(*) FROM sessions WHERE user_id=0 AND ip=? AND last_active>=?', [$this->ip, $this->now - self::IDLE]) >= self::MAX_ANON_PER_IP) {
            // Every request without a token would otherwise add a session row (and take a node) for 15 minutes.
            $this->ln(); $this->ln('|12 All nodes are busy for your address. Please try again in a few minutes.|07');
            return ['out' => $this->out, 'prompt' => ['mode' => 'pause'], 'download' => null, 'bye' => true, 'token' => null];
        }
        if ($fresh) {
            $tok = bin2hex(random_bytes(32));
            $this->sid = hash('sha256', $tok); $this->newToken = $tok;
            $used = array_map('intval', array_column($this->db->all('SELECT node FROM sessions WHERE last_active>=?', [$this->now - self::IDLE]), 'node'));
            for ($n = 1; in_array($n, $used, true); $n++);
            $this->node = $n;
            $this->S = ['mod' => 'Login', 'step' => 'start', 'stack' => [], 'd' => []];
            $this->db->insert('sessions', ['id' => $this->sid, 'user_id' => 0, 'node' => $n, 'state' => '{}', 'created_at' => $this->now, 'last_active' => $this->now, 'ip' => $this->ip]);
            $input = null; $this->upload = null;
        } else {
            $this->sid = $row['id']; $this->node = (int)$row['node'];
            $this->S = json_decode($row['state'], true) ?: ['mod' => 'Login', 'step' => 'start', 'stack' => [], 'd' => []];
            if ((int)$row['user_id'] > 0) {
                $this->user = $this->db->one('SELECT * FROM users WHERE id=?', [(int)$row['user_id']]);
                if (!$this->user || (int)$this->user['locked']) { $this->user = null; $this->S = ['mod' => 'Login', 'step' => 'start', 'stack' => [], 'd' => []]; $input = null; }
            }
        }

        if (!empty($req['hello']) && !$fresh) {            // page reload: redraw from a safe place
            $input = null; $this->S['stack'] = []; unset($this->S['door'], $this->S['pg']);
            $this->S['mod'] = $this->user ? 'Main' : 'Login'; $this->S['step'] = 'start'; $this->S['d'] = [];
        }
        if ($this->user && isset($this->S['login_at'])) {
            if ((int)($this->S['time_day'] ?? 0) !== intdiv($this->now, 86400)) { $this->user['time_day'] = 0; $this->startClock(); }   // a new day began mid-call
            $this->db->q('UPDATE users SET time_day=?, time_used=? WHERE id=?', [(int)$this->S['time_day'], $this->secondsUsed(), (int)$this->user['id']]);
            if (empty($req['hello']) && $this->minutesLeft() <= 0 && ($this->S['mod'] ?? '') !== 'Login') {
                $this->ln(); $this->ln('|12Your time for today has expired. The clock resets at midnight UTC.|07');
                $this->S['mod'] = 'Login'; $this->S['step'] = 'bye'; $this->S['stack'] = []; $input = null;
            }
        }
        // A caller who still owes a password change may be nowhere but in that dialogue (or logging off),
        // whatever the saved position says and however the request was phrased (a page reload sends hello).
        if ($this->user && (int)$this->user['must_change_pass']
            && !(($this->S['mod'] ?? '') === 'Login' && in_array($this->S['step'] ?? '', ['np', 'np2', 'forced', 'bye'], true) && empty($req['hello']))) {
            $this->S['mod'] = 'Login'; $this->S['step'] = 'forced'; $this->S['stack'] = []; $this->S['d'] = []; $input = null;
            unset($this->S['door'], $this->S['pg']);
        }

        $n = 0;
        do {
            $this->chain = false;
            $cls = 'NN\\Screens\\' . preg_replace('/[^A-Za-z]/', '', (string)$this->S['mod']);
            $m = 's_' . preg_replace('/[^A-Za-z0-9_]/', '', (string)$this->S['step']);
            if (!class_exists($cls) || !method_exists($cls, $m) || ($cls === 'NN\\Screens\\Sysop' && !$this->isSysop())) { $cls = 'NN\\Screens\\' . ($this->user ? 'Main' : 'Login'); $m = 's_start'; $this->S['d'] = []; }
            (new $cls($this))->$m($input);
            $input = null;
        } while ($this->chain && !$this->bye && ++$n < 60);
        if ($this->prompt === null && !$this->bye) $this->prompt = ['mode' => 'pause'];

        if ($this->bye) {
            $this->db->q('DELETE FROM sessions WHERE id=?', [$this->sid]);
        } else {
            $this->db->q('UPDATE sessions SET state=?, last_active=?, user_id=?, doing=? WHERE id=?', [
                json_encode($this->S, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $this->now,
                (int)($this->user['id'] ?? 0), mb_substr((string)($this->S['doing'] ?? ''), 0, 40), $this->sid,
            ]);
        }
        return ['out' => $this->out, 'prompt' => $this->prompt, 'download' => $this->download, 'bye' => $this->bye, 'token' => $this->newToken];
    }
}
