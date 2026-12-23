<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;

final class Bulletins extends Screen
{
    public function s_start(?string $in): void
    {
        $a = $this->a; $a->S['doing'] = 'Bulletins';
        $a->header('Bulletin Menu');
        $rows = $a->db->all('SELECT num, title, updated_at FROM bulletins ORDER BY num');
        $a->ln();
        foreach ($rows as $b) $a->ln('   |08[|14' . str_pad((string)$b['num'], 2, ' ', STR_PAD_LEFT) . '|08] |11' . Ansi::pad($this->e($b['title']), 56) . '|08' . $a->date((int)$b['updated_at'], 'm-d-y'));
        if (!$rows) $a->ln('|08   No bulletins have been posted.');
        $a->ln();
        $a->w('|15 Bulletin # to read |03(ENTER to quit)|14: |07');
        $a->ask('pick', 'line', ['max' => 3]);
    }
    public function s_pick(?string $in): void
    {
        $a = $this->a; $n = (int)$in;
        if (trim((string)$in) === '') { $a->go('Main', 'start'); return; }
        $b = $a->db->one('SELECT * FROM bulletins WHERE num=?', [$n]);
        if (!$b) { $a->go('Bulletins', 'start'); return; }
        $a->header('Bulletin #' . $b['num'] . ' - ' . $this->e($b['title']));
        $lines = [''];
        foreach (Ansi::wrap($b['body'], 76) as $l) $lines[] = '|07 ' . $l;
        $lines[] = '';
        $a->pager($lines, 'Bulletins', 'start');
    }
}
