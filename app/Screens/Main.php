<?php
declare(strict_types=1);
namespace NN\Screens;

final class Main extends Screen
{
    public function s_start(?string $in): void
    {
        $a = $this->a;
        if (!$a->user) { $a->go('Login', 'start'); return; }
        $a->S['stack'] = []; $a->S['d'] = [];
        $items = [
            'M' => 'Message Menu', 'F' => 'File Menu', 'D' => 'Doors (Online Programs)', 'B' => 'Bulletins',
            'N' => 'News / Announcements', 'U' => 'Userlog', 'W' => "Who's Online", 'L' => 'Last Callers',
            'O' => 'One-Liners Wall', 'C' => 'Comment to the Sysop', 'P' => 'Page the Sysop', 'Y' => 'Your Settings',
            'X' => 'Expert Mode Toggle', 'G' => 'Goodbye (Log Off)',
        ];
        if ($a->isSysop()) $items['S'] = 'Sysop Menu';
        $this->menu($a->cfg['name'] . ' - Main Menu', $items, 'Main Menu Command');
        $a->ask('cmd', 'key');
    }

    public function s_cmd(?string $in): void
    {
        $a = $this->a; $k = $this->key($in);
        $a->ln($k === '' ? '' : $this->e($k));
        switch ($k) {
            case 'M': $a->go('Messages', 'start', []); break;
            case 'F': $a->go('Files', 'start', []); break;
            case 'D': $a->go('Doors', 'start', []); break;
            case 'B': $a->go('Bulletins', 'start', []); break;
            case 'N': $a->go('News', 'start', []); break;
            case 'U': $a->go('Users', 'log', []); break;
            case 'W': $a->go('Users', 'who', []); break;
            case 'L': $a->go('Users', 'callers', []); break;
            case 'O': $a->go('OneLiners', 'start', []); break;
            case 'Y': $a->go('Settings', 'start', []); break;
            case 'C': $a->go('Messages', 'comment', []); break;
            case 'P': $a->go('Main', 'page', []); break;
            case 'S': if ($a->isSysop()) { $a->go('Sysop', 'start', []); break; } $a->go('Main', 'start'); break;
            case 'X':
                $x = (int)$a->user['expert'] ? 0 : 1;
                $a->db->update('users', ['expert' => $x], 'id=?', [(int)$a->user['id']]); $a->reloadUser();
                $a->ln(' |10Expert mode ' . ($x ? 'ON - menus are hidden; press ? to see one.' : 'OFF.') . '|07');
                $a->go('Main', 'start'); break;
            case 'G':
                $a->w(' |11Log off - are you sure? |03(Y/n)|14: |07'); $a->ask('bye', 'key'); break;
            case '?':
                $ex = (int)$a->user['expert']; $a->user['expert'] = 0; $this->s_start(null); $a->user['expert'] = $ex; break;
            default: $a->go('Main', 'start');
        }
    }

    public function s_bye(?string $in): void
    {
        if ($this->key($in) === 'N') { $this->a->ln('N'); $this->a->go('Main', 'start'); return; }
        $this->a->ln('Y'); $this->a->go('Login', 'bye');
    }

    public function s_page(?string $in): void
    {
        $a = $this->a;
        $a->ln(); $a->w('|11 Paging ' . $this->e($a->cfg['sysop']) . ' |08');
        for ($i = 0; $i < 8; $i++) $a->raw("\x07. " . \NN\Ansi::delay(350));
        $a->ln(); $a->ln('|14 The sysop is not at the console right now.|07');
        $a->w(' |11Leave a comment instead? |03(Y/n)|14: |07');
        $a->ask('page2', 'key');
    }
    public function s_page2(?string $in): void
    {
        if ($this->key($in) === 'N') { $this->a->ln('N'); $this->a->go('Main', 'start'); return; }
        $this->a->ln('Y'); $this->a->go('Messages', 'comment', []);
    }
}
