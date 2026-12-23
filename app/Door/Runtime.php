<?php
declare(strict_types=1);
namespace NN\Door;

use NN\Ansi;
use NN\App;

/**
 * Runs a compiled door one turn at a time. State between turns ($a->S['door']) is just
 * scene + program counter + call stack + temp vars, so a door suspends at every @pause/@key/@input/@menu.
 * Player vars live in door_state (one JSON row per door+user), globals in the row with user_id 0.
 */
final class Runtime
{
    private const MAX_STEPS = 60000;       // instructions per turn
    private const MAX_OUT = 262144;        // bytes of output per turn
    private const MAX_DELAY = 25000;       // ms of client-side delays per turn
    private const MAX_VARS = 400;
    private const MAX_DEPTH = 24;
    private const MAX_SECONDS = 3.0;       // wall-clock time per turn
    private const MAX_STATE = 131072;      // bytes of JSON per saved variable set (player, globals, temp)
    private const MAX_NEWS_TURN = 5;       // @news lines per turn
    private const KEEP_NEWS = 300;         // news lines kept per door

    private array $c;                      // compiled door
    private array $st;                     // run state (reference into session)
    private array $P; private bool $pDirty = false;
    private ?array $G = null; private bool $gDirty = false;
    private ?array $others = null; private array $oDirty = []; private array $names = [];
    private int $delay = 0; private int $me; private string $dir; private int $newsSent = 0;

    public function __construct(private App $a, private array $door)
    {
        $this->dir = $a->storage('doors') . '/' . basename($door['dir']);
        $c = json_decode((string)@file_get_contents($this->dir . '/compiled.json'), true);
        if (!is_array($c) || ($c['v'] ?? 0) !== 1) throw new DoorError('this door is not installed correctly');
        $this->c = $c; $this->me = (int)$a->user['id'];
        $this->P = $this->load($this->me);
    }

    private function load(int $uid): array
    {
        $j = $this->a->db->val('SELECT data FROM door_state WHERE door_id=? AND user_id=?', [(int)$this->door['id'], $uid]);
        return $j ? (json_decode($j, true) ?: []) : [];
    }
    private function save(int $uid, array $data): void
    {
        $db = $this->a->db; $id = (int)$this->door['id'];
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false || strlen($json) > self::MAX_STATE) throw new DoorError('the door tried to save more data than it is allowed to keep');
        if ($db->val('SELECT 1 FROM door_state WHERE door_id=? AND user_id=?', [$id, $uid])) $db->update('door_state', ['data' => $json, 'updated_at' => $this->a->now], 'door_id=? AND user_id=?', [$id, $uid]);
        else $db->insert('door_state', ['door_id' => $id, 'user_id' => $uid, 'data' => $json, 'updated_at' => $this->a->now]);
    }
    private function flush(): void
    {
        if ($this->pDirty) $this->save($this->me, $this->P);
        if ($this->gDirty) $this->save(0, $this->G);
        foreach (array_keys($this->oDirty) as $uid) $this->save($uid, $this->others[$uid]);
        if ($this->newsSent) {                         // keep only the newest lines
            $cut = $this->a->db->val('SELECT id FROM door_news WHERE door_id=? ORDER BY id DESC LIMIT 1 OFFSET ' . self::KEEP_NEWS, [(int)$this->door['id']]);
            if ($cut !== null) $this->a->db->q('DELETE FROM door_news WHERE door_id=? AND id<=?', [(int)$this->door['id'], (int)$cut]);
        }
    }

    /** One turn. Returns false when the door has ended. */
    public function run(?string $input, bool $start = false): bool
    {
        $a = $this->a;
        if ($start || !isset($a->S['door']['scene'])) $a->S['door'] = ['id' => (int)$this->door['id'], 'scene' => $this->c['entry'], 'pc' => 0, 'stack' => [], 't' => [], 'wait' => null];
        $this->st = &$a->S['door'];
        try {
            $r = $this->resume($input);
            $alive = $r === null ? true : ($r && $this->exec());
        } catch (DoorError $e) {
            $a->ln(); $a->ln('|12 Door error in scene "' . Ansi::esc((string)($this->st['scene'] ?? '?')) . '": ' . Ansi::esc($e->getMessage()) . '|07');
            $alive = false;
        }
        try {
            $this->flush();
            if ($alive && strlen((string)json_encode($this->st['t'] ?? [], JSON_INVALID_UTF8_SUBSTITUTE)) > self::MAX_STATE) throw new DoorError('the door is holding too much temporary data');
        } catch (DoorError $e) {
            $a->ln(); $a->ln('|12 Door error: ' . Ansi::esc($e->getMessage()) . '|07');
            $a->prompt = null; $alive = false;
        }
        if (!$alive) unset($a->S['door']);
        return $alive;
    }

    /** Apply the caller's answer to whatever the door was waiting for. null = still waiting, false = door ended. */
    private function resume(?string $input): ?bool
    {
        $w = $this->st['wait'] ?? null;
        if ($w === null) return true;
        $a = $this->a; $in = (string)$input;
        switch ($w[0]) {
            case 'pause': $a->raw("\r\x1b[K"); break;
            case 'key': case 'menu':
                $k = $in === '' ? 'ENTER' : mb_strtoupper(mb_substr($in, 0, 1));
                if ($w[0] === 'key') {
                    if ($w[2] !== '' && ($k === 'ENTER' || !str_contains($w[2], $k))) { $a->ask('run', 'key'); return null; }
                    $a->ln($k === 'ENTER' ? '' : Ansi::esc($k));
                    $this->set($w[1], $k);
                } else {
                    $act = $w[1][$k] ?? $w[1]['*'] ?? null;
                    if ($act === null) { $a->ask('run', 'key'); return null; }
                    $a->ln($k === 'ENTER' ? '' : Ansi::esc($k));
                    $this->st['wait'] = null;
                    return $this->jump($act);
                }
                break;
            case 'in':
                $v = Ansi::esc(mb_substr(trim($in), 0, (int)$w[2]));
                $this->set($w[1], $w[3] ? (int)min(2000000000, (int)preg_replace('/\D/', '', $v)) : $v);
                break;
        }
        $this->st['wait'] = null;
        return true;
    }

    /** @return bool false if the door ends */
    private function jump(array $act): bool
    {
        switch ($act[0]) {
            case 'continue': return true;
            case 'exit': return false;
            case 'return':
                $f = array_pop($this->st['stack']);
                if (!$f) return false;
                [$this->st['scene'], $this->st['pc']] = $f; return true;
            case 'call':
                if (count($this->st['stack']) >= self::MAX_DEPTH) throw new DoorError('@call nested too deeply');
                $this->st['stack'][] = [$this->st['scene'], $this->st['pc']];
            // fall through
            case 'goto':
                if (!isset($this->c['scenes'][$act[1]])) throw new DoorError("no scene '{$act[1]}'");
                $this->st['scene'] = $act[1]; $this->st['pc'] = 0; return true;
        }
        return false;
    }

    private function exec(): bool
    {
        $a = $this->a; $st = &$this->st; $steps = 0; $t0 = microtime(true);
        $var = fn(string $n) => $this->get($n);
        $call = fn(string $f, array $args) => $this->fn($f, $args);
        $a->S['doing'] = mb_substr('Door: ' . $this->door['name'], 0, 40);
        while (true) {
            if (++$steps > self::MAX_STEPS) throw new DoorError('ran too long without waiting for input (endless loop?)');
            if (strlen($a->out) > self::MAX_OUT) throw new DoorError('produced too much output in one turn');
            if (($steps & 63) === 0 && microtime(true) - $t0 > self::MAX_SECONDS) throw new DoorError('took too long without waiting for input');
            $code = $this->c['scenes'][$st['scene']] ?? throw new DoorError('scene vanished');
            if ($st['pc'] >= count($code)) {                       // fell off the end of a scene
                if (!$this->jump(['return'])) return false;
                continue;
            }
            $i = $code[$st['pc']++];
            switch ($i[0]) {
                case 't':
                    $s = '';
                    foreach ($i[1] as $p) $s .= is_string($p) ? $p : Expr::str(Expr::ev($p, $var, $call));
                    $a->w($s . ($i[2] ? "\r\n" : ''));
                    break;
                case 'set': $this->set($i[1], Expr::ev($i[2], $var, $call)); break;
                case 'jf': if (!Expr::truthy(Expr::ev($i[1], $var, $call))) $st['pc'] = $i[2]; break;
                case 'j': $st['pc'] = $i[1]; break;
                case 'goto': case 'call': $this->jump($i); break;
                case 'ret': if (!$this->jump(['return'])) return false; break;
                case 'exit': return false;
                case 'cls': $a->cls(); break;
                case 'delay': $this->wait($i[1]); break;
                case 'fx': $a->raw(Ansi::fx($i[1])); break;
                case 'art': $a->raw(Ansi::art($this->file($this->c['art'][$i[1]]))); break;
                case 'anim': $this->anim($i[1], $i[2], $i[3]); break;
                case 'news':
                    if (++$this->newsSent > self::MAX_NEWS_TURN) break;
                    $a->db->insert('door_news', ['door_id' => (int)$this->door['id'], 'day' => (int)gmdate('Ymd', $a->now), 'body' => mb_substr(Expr::str(Expr::ev($i[1], $var, $call)), 0, 250), 'created_at' => $a->now]);
                    break;
                case 'shownews':
                    $rows = array_reverse($a->db->all('SELECT body FROM door_news WHERE door_id=? ORDER BY id DESC LIMIT ?', [(int)$this->door['id'], (int)$i[1]]));
                    foreach ($rows as $r) $a->ln('  ' . $r['body'] . '|07');
                    if (!$rows) $a->ln('  |08Nothing of note has happened... yet.|07');
                    break;
                case 'pause':
                    $a->w('|08<|07MORE|08>|07'); $st['wait'] = ['pause']; $a->ask('run', 'pause'); return true;
                case 'key': $st['wait'] = ['key', $i[1], $i[2]]; $a->ask('run', 'key'); return true;
                case 'menu': $st['wait'] = ['menu', $i[1]]; $a->ask('run', 'key'); return true;
                case 'in': $st['wait'] = ['in', $i[1], $i[2], $i[3]]; $a->ask('run', 'line', ['max' => $i[2]]); return true;
                default: throw new DoorError('corrupt instruction');
            }
        }
    }

    private function wait(int $ms): void
    {
        if ($this->delay + $ms > self::MAX_DELAY) return;
        $this->delay += $ms; $this->a->raw(Ansi::delay($ms));
    }
    private function file(string $rel): string
    {
        $f = $this->dir . '/' . $rel;
        return is_file($f) ? (string)file_get_contents($f) : '';
    }
    /** Frames are redrawn in place: print, wait, cursor back up, print the next one. */
    private function anim(string $name, int $ms, int $loops): void
    {
        $raw = str_replace(["\r\n", "\r"], "\n", $this->file($this->c['anims'][$name]));
        $frames = []; $cur = []; $curMs = $ms;
        foreach (explode("\n", $raw) as $l) {
            if (preg_match('/^@frame(?:\s+(\d+))?\s*$/', $l, $m)) {
                if ($cur) $frames[] = [$cur, $curMs];
                $cur = []; $curMs = isset($m[1]) ? max(30, min(3000, (int)$m[1])) : $ms; continue;
            }
            $cur[] = $l;
        }
        while ($cur && trim(end($cur)) === '') array_pop($cur);
        if ($cur) $frames[] = [$cur, $curMs];
        if (!$frames) return;
        $h = max(array_map(static fn($f) => count($f[0]), $frames));
        $first = true;
        for ($n = 0; $n < $loops; $n++) foreach ($frames as [$lines, $fms]) {
            $o = $first ? '' : "\x1b[{$h}A";
            for ($r = 0; $r < $h; $r++) $o .= "\r" . Ansi::pipe($lines[$r] ?? '') . "\x1b[K\r\n";
            $this->a->raw($o . "\x1b[0m"); $this->wait($fms); $first = false;
        }
    }

    // ------------------------------------------------------------- variables
    private function get(string $n): mixed
    {
        if (str_starts_with($n, 't.')) return $this->st['t'][substr($n, 2)] ?? 0;
        if (str_starts_with($n, 'g.')) { $this->G ??= $this->load(0); return $this->G[substr($n, 2)] ?? 0; }
        if (str_starts_with($n, 'u.')) {
            $u = $this->a->user;
            return match ($n) { 'u.name' => Ansi::esc($u['handle']), 'u.id' => $this->me, 'u.level' => (int)$u['level'], 'u.sysop' => (int)$this->a->isSysop(), default => 0 };
        }
        if (str_starts_with($n, 'sys.')) {
            $t = $this->a->now;
            return match ($n) { 'sys.date' => (int)gmdate('Ymd', $t), 'sys.day' => intdiv($t, 86400), 'sys.hour' => (int)gmdate('G', $t), 'sys.time' => $t, 'sys.bbs' => Ansi::esc((string)$this->a->cfg['name']), default => 0 };
        }
        return $this->P[$n] ?? 0;
    }
    private function clean(mixed $v): int|float|string
    {
        if (is_string($v)) return mb_substr($v, 0, 2000);
        $v = Expr::num($v);
        return is_float($v) && floor($v) == $v ? (int)$v : $v;
    }
    private function set(string $n, mixed $v): void
    {
        $v = $this->clean($v);
        if (str_starts_with($n, 't.')) { $this->st['t'][substr($n, 2)] = $v; if (count($this->st['t']) > self::MAX_VARS) throw new DoorError('too many temp variables'); return; }
        if (str_starts_with($n, 'g.')) { $this->G ??= $this->load(0); $this->G[substr($n, 2)] = $v; $this->gDirty = true; if (count($this->G) > self::MAX_VARS) throw new DoorError('too many global variables'); return; }
        $this->P[$n] = $v; $this->pDirty = true;
        if (count($this->P) > self::MAX_VARS) throw new DoorError('too many player variables');
    }

    private function others(): array
    {
        if ($this->others === null) {
            $this->others = [];
            foreach ($this->a->db->all('SELECT s.user_id, s.data, u.handle FROM door_state s JOIN users u ON u.id=s.user_id WHERE s.door_id=? AND s.user_id>0 LIMIT 2000', [(int)$this->door['id']]) as $r) {
                $this->others[(int)$r['user_id']] = json_decode($r['data'], true) ?: [];
                $this->names[(int)$r['user_id']] = $r['handle'];
            }
        }
        $this->others[$this->me] = $this->P; $this->names[$this->me] = $this->a->user['handle'];
        return $this->others;
    }

    private function fn(string $f, array $x): mixed
    {
        switch ($f) {
            case 'rand': $lo = (int)Expr::num($x[0]); $hi = (int)Expr::num($x[1]); return $hi <= $lo ? $lo : random_int($lo, $hi);
            case 'chance': return (int)(random_int(1, 100) <= Expr::num($x[0]));
            case 'min': return min(array_map([Expr::class, 'num'], $x));
            case 'max': return max(array_map([Expr::class, 'num'], $x));
            case 'abs': return abs(Expr::num($x[0]));
            case 'int': return (int)floor(Expr::num($x[0]));
            case 'round': return (int)round(Expr::num($x[0]));
            case 'clamp': return max(Expr::num($x[1]), min(Expr::num($x[2]), Expr::num($x[0])));
            case 'len': return Ansi::vlen(Expr::str($x[0]));
            case 'upper': return mb_strtoupper(Expr::str($x[0]));
            case 'lower': return mb_strtolower(Expr::str($x[0]));
            case 'pad': return Ansi::pad(Expr::str($x[0]), min(80, (int)Expr::num($x[1])));
            case 'lpad': return Ansi::lpad(Expr::str($x[0]), min(80, (int)Expr::num($x[1])));
            case 'center': return Ansi::center(Expr::str($x[0]), min(80, (int)Expr::num($x[1])));
            case 'str': return Expr::str($x[0]);
            case 'num': return number_format((float)Expr::num($x[0]));
            case 'substr': return mb_substr(Expr::str($x[0]), (int)Expr::num($x[1]), isset($x[2]) ? (int)Expr::num($x[2]) : null);
            case 'repeat': return str_repeat(mb_substr(Expr::str($x[0]), 0, 20), max(0, min(80, (int)Expr::num($x[1]))));
            case 'has': $n = strtolower(Expr::str($x[0])); return (int)(str_starts_with($n, 't.') ? isset($this->st['t'][substr($n, 2)]) : isset($this->P[$n]));
            case 'rows': return count($this->c['tables'][Expr::str($x[0])]['rows'] ?? []);
            case 'cell':
                $t = $this->c['tables'][Expr::str($x[0])] ?? throw new DoorError('no table ' . Expr::str($x[0]));
                $col = array_search(strtolower(Expr::str($x[2])), $t['cols'], true);
                if ($col === false) throw new DoorError('table ' . Expr::str($x[0]) . ' has no column ' . Expr::str($x[2]));
                return $t['rows'][(int)Expr::num($x[1]) - 1][$col] ?? 0;
            case 'pcount': return count($this->others());
            case 'ptop':
                $all = $this->others(); $k = strtolower(Expr::str($x[0]));
                uasort($all, static fn($p, $q) => Expr::num($q[$k] ?? 0) <=> Expr::num($p[$k] ?? 0));
                return array_keys($all)[(int)Expr::num($x[1]) - 1] ?? 0;
            case 'pget': return $this->others()[(int)Expr::num($x[0])][strtolower(Expr::str($x[1]))] ?? 0;
            case 'pname': $this->others(); return Ansi::esc($this->names[(int)Expr::num($x[0])] ?? 'nobody');
            case 'pfind':
                $this->others(); $want = mb_strtolower(Ansi::strip(Expr::str($x[0])));
                if ($want === '') return 0;
                foreach ($this->names as $id => $h) if (str_starts_with(mb_strtolower($h), $want)) return $id;
                return 0;
            case 'pset':
                $uid = (int)Expr::num($x[0]); $k = strtolower(Expr::str($x[1]));
                if (!preg_match('/^[a-z_][a-z0-9_]{0,31}$/', $k)) throw new DoorError('pset: bad variable name');
                if ($uid === $this->me) { $this->set($k, $x[2]); return 1; }
                if (!isset($this->others()[$uid])) return 0;
                $this->others[$uid][$k] = $this->clean($x[2]); $this->oDirty[$uid] = true; return 1;
        }
        throw new DoorError("unknown function $f()");
    }
}
