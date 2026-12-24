<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;
use NN\Door\DoorError;
use NN\Door\Package;
use NN\Door\Runtime;

/**
 * Door menu: global doors (installed by the sysop), doors other callers have chosen to share, and the caller's own.
 * A caller's door is private until they share it; the sysop can switch any door off, which also hides a shared one.
 */
final class Doors extends Screen
{
    private function list(): array
    {
        $a = $this->a;
        return array_merge(
            $a->db->all('SELECT * FROM doors WHERE owner_id=0 AND (enabled=1 OR ?=1) ORDER BY id', [$a->isSysop() ? 1 : 0]),
            $a->db->all('SELECT d.*, u.handle FROM doors d JOIN users u ON u.id=d.owner_id WHERE d.owner_id<>0 AND d.owner_id<>? AND d.shared=1 AND d.enabled=1 ORDER BY d.id', [(int)$a->user['id']]),
            $a->db->all('SELECT * FROM doors WHERE owner_id=? ORDER BY id', [(int)$a->user['id']])
        );
    }
    /** May this caller run the door? Global and enabled, their own, or shared by its owner and not switched off. */
    private function canRun(array $d): bool
    {
        $a = $this->a; $owner = (int)$d['owner_id'];
        if ($owner === (int)$a->user['id']) return true;
        if ($owner === 0) return (int)$d['enabled'] === 1 || $a->isSysop();
        return (int)$d['shared'] === 1 && (int)$d['enabled'] === 1;
    }

    public function s_start(?string $in): void
    {
        $a = $this->a; $a->S['d'] = []; unset($a->S['door']); $a->S['doing'] = 'Door menu';
        $a->header('Doors - Online Programs');
        $a->ln();
        $n = 0; $section = 0; $me = (int)$a->user['id'];
        foreach ($this->list() as $d) {
            $owner = (int)$d['owner_id']; $sec = $owner === 0 ? 0 : ($owner === $me ? 2 : 1);
            if ($sec !== $section) { $section = $sec; $a->ln(); $a->ln($sec === 1 ? '|03   ── Doors shared by other callers ──' : '|03   ── Your own doors ──'); }
            $tag = '';
            if ($sec === 1) $tag = ' |08by |03' . $this->e($d['handle']);
            elseif ($sec === 2) $tag = !(int)$d['enabled'] ? ' |12(switched off by the sysop)' : ((int)$d['shared'] ? ' |10(shared)' : ' |08(private)');
            elseif (!(int)$d['enabled']) $tag = ' |12(off)';
            $a->ln('   |08[|14' . str_pad((string)++$n, 2, ' ', STR_PAD_LEFT) . '|08] |15' . Ansi::pad($this->e($d['name']), 33) . ' |03' . $this->e(mb_substr($d['descr'], 0, $sec ? 20 : 36)) . $tag);
        }
        if (!$n) $a->ln('|08   No doors are installed.');
        $a->ln();
        $a->ln('   |03── Make your own ──');
        $a->ln('   |08[|14H|08] |11How to write a door            |08[|14R|08] |11Read the full DoorScript reference');
        $a->ln('   |08[|14E|08] |11Download the example door      |08[|14U|08] |11Upload your door (.zip)');
        $a->ln('   |08[|14S|08] |11Share or unshare your door     |08[|14X|08] |11Delete one of your doors');
        $a->ln('   |08[|14Q|08] |11Quit to Main Menu');
        $this->cmdPrompt('Door # or command', '');
        $a->ask('cmd', 'line', ['max' => 3]);
    }

    public function s_cmd(?string $in): void
    {
        $a = $this->a; $c = strtoupper(trim((string)$in));
        if (ctype_digit($c)) {
            $door = $this->list()[(int)$c - 1] ?? null;
            if (!$door) { $a->go('Doors', 'start'); return; }
            if ((int)$door['owner_id'] !== 0 && (int)$door['owner_id'] !== (int)$a->user['id']) {
                // A caller wrote this door, so say so before it takes over the screen: it could imitate a BBS prompt.
                $a->ln();
                $a->ln(' |14"' . $this->e($door['name']) . '"|07 was written by the caller |15' . $this->e($door['handle']) . '|07, not by ' . $this->e($a->cfg['name']) . '.');
                $a->ln(' |07The BBS never asks for your password or authenticator code inside a door.');
                $a->S['d'] = ['go' => (int)$door['id']];
                $a->pause('Doors', 'go'); return;
            }
            $this->launch($door); return;
        }
        switch ($c) {
            case 'U':
                $a->ln(' |07A door is a .zip of Markdown files with |15door.md|07 at the top level (see |15H|07 and |15R|07).');
                $a->ln(' |07It is validated before it is installed, and it is private to you until you share');
                $a->ln(' |07it with |15S|07. Uploading a door with the same id replaces your earlier version.');
                $a->ln(' |07Limit: ' . Package::MAX_USER_DOORS . ' doors per caller, ' . self::MAX_ZIP_KB . ' KB per .zip.');
                $a->w('|15 Choose your door .zip |03(ENTER to cancel)|14: |07');
                $a->ask('up', 'upload', ['max_kb' => self::MAX_ZIP_KB, 'accept' => '.zip']); break;
            case 'X': $a->w('|15 Number of YOUR door to delete|14: |07'); $a->ask('del', 'line', ['max' => 3]); break;
            case 'S':
                $a->ln(' |07A shared door is listed for every caller, with your handle beside it. Each caller');
                $a->ln(' |07gets their own saved game. Share again to make it private; that keeps the saves.');
                $a->w('|15 Number of YOUR door to share or unshare |03(ENTER to cancel)|14: |07'); $a->ask('share', 'line', ['max' => 3]); break;
            case 'R': $a->cls(); $a->pager(self::reference(), 'Doors', 'start'); break;
            case 'H':
                $lines = [];
                foreach (explode("\n", (string)@file_get_contents(dirname(__DIR__) . '/art/doorhelp.ans')) as $l) $lines[] = rtrim($l);
                $a->cls(); $a->pager($lines, 'Doors', 'start'); break;
            case 'E':
                $a->download = ['url' => 'api.php?dl=example', 'name' => 'example-door.zip'];
                $a->ln(' |10Sending |15example-door.zip|10 - unzip it, read door.md, change it, zip it, upload it.|07');
                $a->pause('Doors', 'start'); break;
            case 'Q': case '': $a->go('Main', 'start'); break;
            default: $a->go('Doors', 'start');
        }
    }

    public const MAX_ZIP_KB = 2048;

    private function launch(array $door): void
    {
        $this->a->db->q('UPDATE doors SET runs=runs+1 WHERE id=?', [(int)$door['id']]);
        $this->turn($door, null, true);
    }
    /** After the "written by a caller" notice. */
    public function s_go(?string $in): void
    {
        $a = $this->a;
        $door = $a->db->one('SELECT * FROM doors WHERE id=?', [(int)($a->S['d']['go'] ?? 0)]);
        if (!$door || !$this->canRun($door)) { $a->go('Doors', 'start'); return; }
        $this->launch($door);
    }
    public function s_share(?string $in): void
    {
        $a = $this->a; $in = trim((string)$in);
        if ($in === '') { $a->go('Doors', 'start'); return; }
        $door = ctype_digit($in) ? ($this->list()[(int)$in - 1] ?? null) : null;
        if (!$door || (int)$door['owner_id'] !== (int)$a->user['id']) { $a->ln(' |12That is not one of your doors.|07'); $a->pause('Doors', 'start'); return; }
        $now = (int)$door['shared'] ? 0 : 1;
        $a->db->update('doors', ['shared' => $now], 'id=? AND owner_id=?', [(int)$door['id'], (int)$a->user['id']]);
        if ($now) {
            $a->ln(' |10"' . $this->e($door['name']) . '" is now shared: every caller can see and play it.|07');
            if (!(int)$door['enabled']) $a->ln(' |14The sysop has switched this door off, so it stays hidden until that changes.|07');
        } else $a->ln(' |10"' . $this->e($door['name']) . '" is private again: only you can see and play it.|07');
        $a->pause('Doors', 'start');
    }
    /** The language reference is the example door's own door.md, shown here so nobody has to download it to read it. */
    public static function reference(): array
    {
        $src = (string)@file_get_contents(dirname(__DIR__, 2) . '/doors/example/door.md');
        $src = preg_replace('/\A---\R.*?\R---\R/s', '', str_replace("\r", '', $src)) ?? $src;   // drop the manifest header
        $out = [];
        foreach (explode("\n", trim($src)) as $l) {
            $colour = str_starts_with($l, '# ') ? '|14' : (str_starts_with($l, '## ') ? '|11' : (str_starts_with($l, '    ') ? '|10' : '|07'));
            $l = preg_replace('/^#{1,2} /', '', rtrim($l));
            $indent = strlen($l) - strlen(ltrim($l));
            $indent = min($indent, 40);
            foreach (explode("\n", wordwrap(ltrim($l), 76 - $indent, "\n", true)) as $part) $out[] = $colour . ' ' . str_repeat(' ', $indent) . Ansi::esc($part);
        }
        $out[] = ''; $out[] = '|08 This is door.md from the example door; |15E|08 on the door menu downloads it.|07';
        return $out;
    }

    private function turn(array $door, ?string $in, bool $start = false): void
    {
        $a = $this->a;
        try {
            if ($start) $a->cls();
            $alive = (new Runtime($a, $door))->run($in, $start);
        } catch (DoorError $e) { $a->ln(' |12' . $this->e($e->getMessage()) . '|07'); $alive = false; unset($a->S['door']); }
        if (!$alive) { $a->ln(); $a->ln('|08 Returning to ' . $this->e($a->cfg['name']) . ' ...|07'); $a->pause('Doors', 'start'); }
    }

    public function s_run(?string $in): void
    {
        $a = $this->a;
        $door = $a->db->one('SELECT * FROM doors WHERE id=?', [(int)($a->S['door']['id'] ?? 0)]);
        if (!$door || !$this->canRun($door)) { unset($a->S['door']); $a->go('Doors', 'start'); return; }
        $this->turn($door, $in);
    }

    public function s_up(?string $in): void
    {
        $a = $this->a; $up = $a->upload;
        if (!$up) { $a->go('Doors', 'start'); return; }
        $r = Package::installZip($a->db, $a->storage(), $up['tmp'], (int)$a->user['id']);
        @unlink($up['tmp']);
        $a->pager(self::report($r), 'Doors', 'start');
    }
    public static function report(array $r): array
    {
        $lines = [''];
        if ($r['ok']) $lines[] = ' |10Door "' . Ansi::esc($r['door']['name']) . '" v' . Ansi::esc($r['door']['version']) . ' passed validation and is installed.|07';
        else {
            $lines[] = ' |12The door was NOT installed. The validator found ' . count($r['errors']) . ' problem(s):|07';
            foreach (array_slice($r['errors'], 0, 40) as $e) $lines[] = '   |12* |07' . Ansi::esc(mb_substr($e, 0, 72));
        }
        foreach (array_slice($r['warnings'], 0, 10) as $w) $lines[] = '   |14! |07' . Ansi::esc(mb_substr($w, 0, 72));
        $lines[] = '';
        return $lines;
    }

    public function s_del(?string $in): void
    {
        $a = $this->a; $door = $this->list()[(int)$in - 1] ?? null;
        if (!$door || (int)$door['owner_id'] !== (int)$a->user['id']) { $a->ln(' |12That is not one of your doors.|07'); $a->pause('Doors', 'start'); return; }
        Package::delete($a->db, $a->storage(), $door);
        $a->ln(' |10Deleted.|07'); $a->pause('Doors', 'start');
    }
}
