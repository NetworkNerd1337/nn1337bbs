<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;
use NN\App;

final class News extends Screen
{
    /** Sysop-written body may contain pipe colour codes. */
    public static function render(App $a, array $n): array
    {
        $out = ['|01 ┌' . str_repeat('─', 74) . '┐',
                '|01 │ |14' . Ansi::pad(Ansi::esc($n['title']), 50) . '|03' . Ansi::lpad($a->date((int)$n['created_at'], 'm-d-y') . ' |08by|03 ' . Ansi::esc($n['author']), 22) . ' |01│',
                '|01 └' . str_repeat('─', 74) . '┘'];
        foreach (Ansi::wrap($n['body'], 74) as $l) $out[] = '|07   ' . $l;
        $out[] = '';
        return $out;
    }

    public function s_start(?string $in): void
    {
        $a = $this->a; $a->S['doing'] = 'Reading news';
        $a->header('News & Announcements');
        $rows = $a->db->all('SELECT * FROM news ORDER BY id DESC LIMIT 20');
        $lines = [];
        foreach ($rows as $n) foreach (self::render($a, $n) as $l) $lines[] = $l;
        if (!$lines) $lines = ['', '|08   No news is good news.', ''];
        $a->pager($lines, 'Main', 'start');
    }
}
