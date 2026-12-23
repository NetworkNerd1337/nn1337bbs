<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;
use NN\App;

abstract class Screen
{
    public function __construct(protected App $a) {}

    /** Scratch data of the current screen (persisted between requests). */
    protected function &d(): array
    {
        if (!isset($this->a->S['d']) || !is_array($this->a->S['d'])) $this->a->S['d'] = [];
        return $this->a->S['d'];
    }
    protected function key(?string $in): string { return strtoupper(mb_substr(trim((string)$in), 0, 1)); }
    protected function e(mixed $s): string { return Ansi::esc((string)$s); }

    /** Two-column TriBBS-style command box. $items: key => label. */
    protected function menu(string $title, array $items, string $what): void
    {
        $a = $this->a;
        $a->S['doing'] = $title;
        if ($a->user && (int)$a->user['expert']) { $this->cmdPrompt($what, implode('', array_keys($items))); return; }
        $a->header($title);
        $keys = array_keys($items); $half = (int)ceil(count($keys) / 2);
        $a->ln('|01┌' . str_repeat('─', 38) . '┬' . str_repeat('─', 38) . '┐');
        for ($i = 0; $i < $half; $i++) {
            $row = '|01│';
            foreach ([$i, $i + $half] as $j) {
                $cell = isset($keys[$j]) ? ' |08[|14' . $keys[$j] . '|08] |11' . $items[$keys[$j]] : '';
                $row .= Ansi::pad($cell, 38) . '|01│';
            }
            $a->ln($row);
        }
        $a->ln('|01└' . str_repeat('─', 38) . '┴' . str_repeat('─', 38) . '┘|07');
        $this->cmdPrompt($what, '');
    }
    protected function cmdPrompt(string $what, string $keys): void
    {
        $a = $this->a;
        $a->ln();
        $a->w('|08[|03Node |11' . $a->node . '|08] [|03Time Left: |11' . $a->minutesLeft() . '|08] |15' . $what . ($keys ? " |08(|07$keys|08)" : '') . '|14: |07');
    }
}
