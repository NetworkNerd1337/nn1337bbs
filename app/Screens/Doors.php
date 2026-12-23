<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;
use NN\Door\DoorError;
use NN\Door\Package;
use NN\Door\Runtime;

/** Door menu: global doors (installed by the sysop) plus each caller's private doors. */
final class Doors extends Screen
{
    private function list(): array
    {
        $a = $this->a;
        return array_merge(
            $a->db->all('SELECT * FROM doors WHERE owner_id=0 AND (enabled=1 OR ?=1) ORDER BY id', [$a->isSysop() ? 1 : 0]),
            $a->db->all('SELECT * FROM doors WHERE owner_id=? ORDER BY id', [(int)$a->user['id']])
        );
    }

    public function s_start(?string $in): void
    {
        $a = $this->a; $a->S['d'] = []; unset($a->S['door']); $a->S['doing'] = 'Door menu';
        $a->header('Doors - Online Programs');
        $a->ln();
        $n = 0; $mine = false;
        foreach ($this->list() as $d) {
            if ((int)$d['owner_id'] && !$mine) { $mine = true; $a->ln(); $a->ln('|03   ── Your private doors ──'); }
            $a->ln('   |08[|14' . str_pad((string)++$n, 2, ' ', STR_PAD_LEFT) . '|08] |15' . Ansi::pad($this->e($d['name']), 34) . '|03' . $this->e(mb_substr($d['descr'], 0, 36)) . ((int)$d['enabled'] ? '' : ' |12(off)'));
        }
        if (!$n) $a->ln('|08   No doors are installed.');
        $a->ln();
        $a->ln('   |08[|14U|08] |11Upload your own door (.zip)    |08[|14H|08] |11How to write a door');
        $a->ln('   |08[|14X|08] |11Delete one of your doors       |08[|14E|08] |11Download the example door');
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
            $a->db->q('UPDATE doors SET runs=runs+1 WHERE id=?', [(int)$door['id']]);
            $this->turn($door, null, true); return;
        }
        switch ($c) {
            case 'U':
                $a->ln(' |07A door is a .zip of Markdown files (see |15H|07). It is validated before it is installed,');
                $a->ln(' |07and only you can see and run it. Limit: ' . Package::MAX_USER_DOORS . ' doors per caller.');
                $a->w('|15 Choose your door .zip |03(ENTER to cancel)|14: |07');
                $a->ask('up', 'upload', ['max_kb' => 2048, 'accept' => '.zip']); break;
            case 'X': $a->w('|15 Number of YOUR door to delete|14: |07'); $a->ask('del', 'line', ['max' => 3]); break;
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
        $ok = $door && ((int)$door['owner_id'] === (int)$a->user['id'] || ((int)$door['owner_id'] === 0 && ((int)$door['enabled'] || $a->isSysop())));
        if (!$ok) { $a->go('Doors', 'start'); return; }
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
