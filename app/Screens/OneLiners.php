<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;

final class OneLiners extends Screen
{
    public const MAX_PER_HOUR = 5;

    public function s_start(?string $in): void
    {
        $a = $this->a; $a->S['doing'] = 'One-liners';
        $a->header('One-Liners Wall');
        $a->ln();
        $rows = array_reverse($a->db->all('SELECT * FROM oneliners ORDER BY id DESC LIMIT 14'));
        foreach ($rows as $r) $a->ln(' |03' . Ansi::lpad($this->e($r['handle']), 20) . '|08: |07' . $this->e($r['body']));
        if (!$rows) $a->ln('|08   The wall is blank. Be the first to tag it.');
        $a->ln();
        $a->w('|15 Add your own? |03(y/N)|14: |07');
        $a->ask('yn', 'key');
    }
    public function s_yn(?string $in): void
    {
        $a = $this->a;
        if ($this->key($in) !== 'Y') { $a->ln('N'); $a->go('Main', 'start'); return; }
        $a->ln('Y'); $a->w('|11 > |07'); $a->ask('add', 'line', ['max' => 56]);
    }
    public function s_add(?string $in): void
    {
        $a = $this->a; $t = trim((string)$in);
        if ($t !== '' && !$a->allow('ol', self::MAX_PER_HOUR, 3600)) { $a->ln(' |12Only ' . self::MAX_PER_HOUR . ' one-liners an hour. Try again a little later.|07'); $a->pause('Main', 'start'); return; }
        if ($t !== '') $a->db->insert('oneliners', ['user_id' => (int)$a->user['id'], 'handle' => $a->user['handle'], 'body' => mb_substr($t, 0, 56), 'created_at' => $a->now]);
        $a->go('OneLiners', 'start');
    }
}
