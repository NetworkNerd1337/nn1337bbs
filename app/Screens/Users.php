<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;
use NN\App;

final class Users extends Screen
{
    public function s_log(?string $in): void
    {
        $a = $this->a; $a->S['doing'] = 'Userlog';
        $a->header('Userlog');
        $lines = ['|03 ' . Ansi::pad('Handle', 22) . Ansi::pad('Calling From', 28) . Ansi::pad('Level', 7) . Ansi::pad('Calls', 7) . 'Last On', '|01 ' . str_repeat('─', 76)];
        foreach ($a->db->all('SELECT * FROM users ORDER BY handle_lc LIMIT 500') as $u) {
            $lines[] = ' ' . ((int)$u['level'] >= App::SYSOP ? '|14' : '|11') . Ansi::pad($this->e($u['handle']), 22) . '|07' . Ansi::pad($this->e($u['location']), 28)
                . Ansi::pad((string)$u['level'], 7) . Ansi::pad((string)$u['calls'], 7) . '|08' . ($u['last_on'] ? $a->date((int)$u['last_on'], 'm-d-y') : 'never');
        }
        $a->pager($lines, 'Main', 'start');
    }

    public function s_who(?string $in): void
    {
        $a = $this->a;
        $a->header("Who's Online");
        $lines = ['|03 ' . Ansi::pad('Node', 6) . Ansi::pad('Handle', 22) . Ansi::pad('Calling From', 26) . 'Activity', '|01 ' . str_repeat('─', 76)];
        $rows = $a->db->all('SELECT s.node, s.doing, u.handle, u.location FROM sessions s LEFT JOIN users u ON u.id=s.user_id WHERE s.last_active>=? ORDER BY s.node', [$a->now - App::IDLE]);
        foreach ($rows as $r) {
            $lines[] = ' |14' . Ansi::pad((string)$r['node'], 6) . '|11' . Ansi::pad($this->e($r['handle'] ?? '(logging on)'), 22) . '|07' . Ansi::pad($this->e($r['location'] ?? ''), 26)
                . '|03' . $this->e((int)$r['node'] === $a->node ? "Who's Online" : $r['doing']);
        }
        $a->pager($lines, 'Main', 'start');
    }

    public function s_callers(?string $in): void
    {
        $a = $this->a;
        $a->header('Last Callers');
        $lines = ['|03 ' . Ansi::pad('Caller #', 10) . Ansi::pad('Handle', 22) . Ansi::pad('Calling From', 26) . Ansi::pad('Node', 6) . 'Logged On (UTC)', '|01 ' . str_repeat('─', 76)];
        foreach ($a->db->all('SELECT * FROM callers ORDER BY id DESC LIMIT 20') as $c) {
            $lines[] = ' |08' . Ansi::pad('#' . $c['id'], 10) . '|11' . Ansi::pad($this->e($c['handle']), 22) . '|07' . Ansi::pad($this->e($c['location']), 26) . Ansi::pad((string)$c['node'], 6) . '|03' . $a->date((int)$c['at']);
        }
        $a->pager($lines, 'Main', 'start');
    }
}
