<?php
declare(strict_types=1);
namespace NN\Screens;

/**
 * Classic line editor. Use: $a->call('Editor', 'start', '<return step>', ['title' => ..]);
 * On return $a->S['edited'] holds the text, or null if the caller aborted.
 */
final class Editor extends Screen
{
    private const MAX_LINES = 80;

    public function s_start(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $d['lines'] = [];
        $a->ln();
        $a->ln('|03 ' . ($d['title'] ?? 'Enter your text') . '|08 - up to ' . self::MAX_LINES . ' lines.');
        $a->ln('|08 Commands on a line by themselves: |15/S|08 save  |15/A|08 abort  |15/L|08 list  |15/D|08 delete last line');
        $a->ln('|01 ' . str_repeat('─', 76) . '|07');
        $this->next();
    }
    private function next(): void
    {
        $n = count($this->d()['lines']) + 1;
        $this->a->w('|08' . str_pad((string)$n, 2, ' ', STR_PAD_LEFT) . ': |07');
        $this->a->ask('line', 'line', ['max' => 74]);
    }
    public function s_line(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $l = rtrim((string)$in);
        switch (strtoupper($l)) {
            case '/A': $a->S['edited'] = null; $a->ln(' |12Aborted.|07'); $a->ret(); return;
            case '/S':
                $text = trim(implode("\n", $d['lines']));
                $a->S['edited'] = $text === '' ? null : $text;
                $a->ret(); return;
            case '/L':
                foreach ($d['lines'] as $i => $x) $a->ln('|08' . str_pad((string)($i + 1), 2, ' ', STR_PAD_LEFT) . ': |07' . $this->e($x));
                break;
            case '/D': array_pop($d['lines']); $a->ln(' |08(last line deleted)|07'); break;
            default:
                $d['lines'][] = mb_substr($l, 0, 74);
                if (count($d['lines']) >= self::MAX_LINES) { $a->ln(' |14Message full - saving.|07'); $a->S['edited'] = trim(implode("\n", $d['lines'])); $a->ret(); return; }
        }
        $this->next();
    }
}
