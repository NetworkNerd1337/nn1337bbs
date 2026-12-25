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

    public const PAGES_PER_10_MIN = 3;
    public const AT_CONSOLE = 300;      // a sysop who pressed a key this recently counts as being at the console

    /** There is no live connection to push to: a page is left for the sysop and shown at their next menu prompt. */
    public function s_page(?string $in): void
    {
        $a = $this->a; $a->ln();
        if ($a->isSysop()) { $a->ln('|14 You are the sysop. Pages from callers appear above your menu prompt.|07'); $a->pause('Main', 'start'); return; }
        if (!$a->allow('page', self::PAGES_PER_10_MIN, 600, false)) { $a->ln('|12 You have paged the sysop several times already. Give it a few minutes.|07'); $a->pause('Main', 'start'); return; }
        $on = $a->db->one('SELECT s.node, u.handle FROM sessions s JOIN users u ON u.id=s.user_id WHERE u.level>=? AND u.id<>? AND s.last_active>=? ORDER BY s.last_active DESC LIMIT 1',
            [\NN\App::SYSOP, (int)$a->user['id'], $a->now - self::AT_CONSOLE]);
        if (!$on) {
            $a->w('|11 Paging ' . $this->e($a->cfg['sysop']) . ' |08');
            for ($i = 0; $i < 8; $i++) $a->raw("\x07. " . \NN\Ansi::delay(350));
            $a->ln(); $a->ln('|14 The sysop is not at the console right now.|07');
            $a->w(' |11Leave a comment instead? |03(Y/n)|14: |07');
            $a->ask('page2', 'key'); return;
        }
        $d = &$this->d(); $d['pnode'] = (int)$on['node']; $d['pname'] = $on['handle'];
        $a->ln('|10 ' . $this->e($on['handle']) . ' is online on node ' . (int)$on['node'] . '.|07');
        $a->w('|11 What is it about? |03(ENTER to skip)|14: |07');
        $a->ask('page3', 'line', ['max' => 50]);
    }
    public function s_page3(?string $in): void
    {
        $a = $this->a; $d = $this->d();
        if ($a->isSysop() || !$a->allow('page', self::PAGES_PER_10_MIN, 600)) { $a->go('Main', 'start'); return; }
        $a->db->q('DELETE FROM pages WHERE created_at<?', [$a->now - 86400]);
        $a->db->insert('pages', ['from_id' => (int)$a->user['id'], 'handle' => mb_substr((string)$a->user['handle'], 0, 32), 'node' => $a->node,
            'reason' => mb_substr(trim((string)$in), 0, 50), 'created_at' => $a->now]);
        $a->ln(); $a->w('|11 Paging ' . $this->e((string)($d['pname'] ?? $a->cfg['sysop'])) . ' |08');
        for ($i = 0; $i < 5; $i++) $a->raw("\x07. " . \NN\Ansi::delay(350));
        $a->ln(); $a->ln('|10 Your page has been left on the sysop\'s screen.|07');
        $a->ln('|07 It appears the next time they are at a menu. There is no live chat here:');
        $a->ln('|07 look for a reply in your mail, or leave a |15C|07omment with the details.');
        $a->pause('Main', 'start');
    }
    public function s_page2(?string $in): void
    {
        if ($this->key($in) === 'N') { $this->a->ln('N'); $this->a->go('Main', 'start'); return; }
        $this->a->ln('Y'); $this->a->go('Messages', 'comment', []);
    }
}
