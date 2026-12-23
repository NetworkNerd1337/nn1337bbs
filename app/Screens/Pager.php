<?php
declare(strict_types=1);
namespace NN\Screens;

/** "More?" paging and "press any key" pauses. See App::pager() / App::pause(). */
final class Pager extends Screen
{
    private const ROWS = 21;

    public function s_more(?string $in): void
    {
        $a = $this->a; $pg = &$a->S['pg'];
        if ($in !== null && $pg['p'] > 0) {
            $a->raw("\r\x1b[K");
            $k = $this->key($in);
            if ($k === 'N' || $k === 'Q') $pg['p'] = count($pg['l']);
            if ($k === 'C') $pg['ns'] = true;
        }
        if ($pg['p'] >= count($pg['l']) && $in !== null) { $this->done(); return; }
        $n = $pg['ns'] ? count($pg['l']) : self::ROWS;
        foreach (array_slice($pg['l'], $pg['p'], $n) as $l) $a->ln($l);
        $pg['p'] += $n;
        if ($pg['p'] < count($pg['l'])) {
            $a->w('|08[|15More|08] |03(|11Y|03)es, (|11N|03)o, (|11C|03)ontinuous? |07');
            $a->ask('more', 'key');
        } else {
            $pg['p'] = max(1, count($pg['l']));
            $a->w('|08[|07Press any key|08]|07 ');
            $a->ask('end', 'pause');
        }
    }

    public function s_end(?string $in): void { $this->a->raw("\r\x1b[K"); $this->done(); }

    private function done(): void
    {
        $a = $this->a;
        [$mod, $step] = $a->S['pg']['ret'];
        $d = $a->S['pgd'] ?? [];
        unset($a->S['pg'], $a->S['pgd']);
        $a->go($mod, $step, $d);
    }
}
