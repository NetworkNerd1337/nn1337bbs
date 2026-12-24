<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;

/** Message conferences (public) plus the private-mail conference (is_mail=1). */
final class Messages extends Screen
{
    public const MAX_POSTS_PER_HOUR = 30;
    private const SLOW_DOWN = 'You have posted ' . self::MAX_POSTS_PER_HOUR . ' messages in the last hour. Try again a little later.';

    private function confs(): array
    {
        return $this->a->db->all('SELECT * FROM conferences WHERE min_level<=? ORDER BY is_mail DESC, id', [$this->a->level()]);
    }
    private function conf(): ?array
    {
        $a = $this->a; $confs = $this->confs();
        foreach ($confs as $c) if ((int)$c['id'] === (int)($a->S['conf'] ?? 0)) return $c;
        foreach ($confs as $c) if (!(int)$c['is_mail']) { $a->S['conf'] = (int)$c['id']; return $c; }
        return $confs[0] ?? null;
    }
    /** SQL filter so private mail is only visible to sender and recipient. */
    private function vis(array $c): array
    {
        if (!(int)$c['is_mail'] ) return ['conf_id=?', [(int)$c['id']]];
        $me = (int)$this->a->user['id'];
        return ['conf_id=? AND (to_id=? OR from_id=?)', [(int)$c['id'], $me, $me]];
    }
    /** The author and the sysop may delete a message; so may the recipient of a piece of private mail. */
    private function canDelete(array $m): bool
    {
        $a = $this->a; $me = (int)$a->user['id'];
        if ((int)$m['from_id'] === $me || $a->isSysop()) return true;
        return (int)$m['to_id'] === $me && (int)$a->db->val('SELECT is_mail FROM conferences WHERE id=?', [(int)$m['conf_id']]) === 1;
    }
    private function lastRead(int $conf): int
    {
        return (int)$this->a->db->val('SELECT last_read FROM msg_ptrs WHERE user_id=? AND conf_id=?', [(int)$this->a->user['id'], $conf]);
    }
    private function setLastRead(int $conf, int $id): void
    {
        $a = $this->a; $me = (int)$a->user['id'];
        $cur = $a->db->val('SELECT last_read FROM msg_ptrs WHERE user_id=? AND conf_id=?', [$me, $conf]);
        if ($cur === null) $a->db->insert('msg_ptrs', ['user_id' => $me, 'conf_id' => $conf, 'last_read' => $id]);
        elseif ($id > (int)$cur) $a->db->update('msg_ptrs', ['last_read' => $id], 'user_id=? AND conf_id=?', [$me, $conf]);
    }

    public function s_start(?string $in): void
    {
        $a = $this->a; $c = $this->conf(); $a->S['d'] = [];
        if (!$c) { $a->ln(' |12No conferences are available.|07'); $a->pause('Main', 'start'); return; }
        [$w, $p] = $this->vis($c);
        $total = (int)$a->db->val("SELECT COUNT(*) FROM messages WHERE $w", $p);
        $new = (int)$a->db->val("SELECT COUNT(*) FROM messages WHERE $w AND id>?", array_merge($p, [$this->lastRead((int)$c['id'])]));
        $this->menu('Message Menu', [
            'A' => 'Area Change (Conference)', 'R' => 'Read Messages', 'N' => 'New Messages in This Area', 'E' => 'Enter a Message',
            'S' => 'Scan All Areas for New', 'P' => 'Personal Mail', 'Q' => 'Quit to Main Menu',
        ], 'Message Command');
        $a->raw("\r\x1b[K");
        $a->ln('|03 Conference: |15' . $this->e($c['name']) . ' |08- |07' . $total . ' message(s), |14' . $new . ' new|07');
        $this->cmdPrompt('Message Command', (int)$a->user['expert'] ? 'ARNESPQ' : '');
        $a->ask('cmd', 'key');
    }

    public function s_cmd(?string $in): void
    {
        $a = $this->a; $k = $this->key($in); $c = $this->conf();
        $a->ln($this->e($k));
        switch ($k) {
            case 'A':
                $a->ln();
                foreach ($this->confs() as $x) $a->ln('   |08[|14' . str_pad((string)$x['id'], 2, ' ', STR_PAD_LEFT) . '|08] |11' . Ansi::pad($this->e($x['name']), 26) . '|07' . $this->e($x['descr']));
                $a->ln(); $a->w('|15 Conference #|14: |07'); $a->ask('area', 'line', ['max' => 4]); break;
            case 'R':
                [$w, $p] = $this->vis($c);
                $r = $a->db->one("SELECT MIN(id) lo, MAX(id) hi FROM messages WHERE $w", $p);
                if (!$r || $r['hi'] === null) { $a->ln(' |08No messages here yet.|07'); $a->pause('Messages', 'start'); break; }
                $a->w("|15 Start at message # |03({$r['lo']}-{$r['hi']}, ENTER=first)|14: |07"); $a->ask('from', 'line', ['max' => 9]); break;
            case 'N': $this->begin($c, $this->lastRead((int)$c['id']) + 1); break;
            case 'P':
                foreach ($this->confs() as $x) if ((int)$x['is_mail']) { $a->S['conf'] = (int)$x['id']; $this->begin($x, 0, true); return; }
                $a->go('Messages', 'start'); break;
            case 'E': $this->compose($c, 0); break;
            case 'S':
                $a->ln();
                foreach ($this->confs() as $x) {
                    [$w, $p] = $this->vis($x);
                    $n = (int)$a->db->val("SELECT COUNT(*) FROM messages WHERE $w AND id>?", array_merge($p, [$this->lastRead((int)$x['id'])]));
                    $a->ln('   |11' . Ansi::pad($this->e($x['name']), 28) . ($n ? '|14' : '|08') . $n . ' new');
                }
                $a->ln(); $a->pause('Messages', 'start'); break;
            case 'Q': $a->go('Main', 'start'); break;
            default: $a->go('Messages', 'start');
        }
    }

    public function s_area(?string $in): void
    {
        foreach ($this->confs() as $x) if ((int)$x['id'] === (int)$in) $this->a->S['conf'] = (int)$x['id'];
        $this->a->go('Messages', 'start');
    }
    public function s_from(?string $in): void { $this->begin($this->conf(), max(0, (int)$in)); }

    private function begin(array $c, int $from, bool $toMeOnly = false): void
    {
        $a = $this->a; [$w, $p] = $this->vis($c);
        if ($toMeOnly) { $w .= ' AND to_id=?'; $p[] = (int)$a->user['id']; }
        $ids = array_map('intval', array_column($a->db->all("SELECT id FROM messages WHERE $w AND id>=? ORDER BY id LIMIT 500", array_merge($p, [$from])), 'id'));
        if (!$ids) { $a->ln(' |08No messages to read.|07'); $a->pause('Messages', 'start'); return; }
        $a->go('Messages', 'show', ['ids' => $ids, 'i' => 0, 'conf' => (int)$c['id']]);
    }

    public function s_show(?string $in): void
    {
        $a = $this->a; $d = &$this->d();
        $m = $a->db->one('SELECT * FROM messages WHERE id=?', [(int)($d['ids'][$d['i']] ?? 0)]);
        if (!$m) { $a->go('Messages', 'start'); return; }
        $this->setLastRead((int)$m['conf_id'], (int)$m['id']);
        $a->S['doing'] = 'Reading messages';
        $a->cls();
        $a->ln('|01 ┌' . str_repeat('─', 76) . '┐');
        $a->ln('|01 │ |03Msg #|15' . Ansi::pad((string)$m['id'], 8) . '|03Date: |07' . Ansi::pad($a->date((int)$m['created_at']) . ' UTC', 24) . '|08(' . ($d['i'] + 1) . ' of ' . count($d['ids']) . ')' . str_repeat(' ', max(0, 25 - strlen((string)($d['i'] + 1) . count($d['ids'])))) . '|01│');
        $a->ln('|01 │ |03From : |11' . Ansi::pad($this->e($m['from_name']), 67) . '|01│');
        $a->ln('|01 │ |03To   : |11' . Ansi::pad($this->e($m['to_name']), 67) . '|01│');
        $a->ln('|01 │ |03Subj : |14' . Ansi::pad($this->e($m['subject']), 67) . '|01│');
        $a->ln('|01 └' . str_repeat('─', 76) . '┘|07');
        foreach (Ansi::wrap($m['body'], 76) as $l) $a->ln(' |07' . $this->e($l));
        $a->ln();
        $can = $this->canDelete($m);
        $a->w('|08[|14N|08]|03ext |08[|14P|08]|03rev |08[|14R|08]|03eply |08[|14A|08]|03gain ' . ($can ? '|08[|14D|08]|03elete ' : '') . '|08[|14Q|08]|03uit|14: |07');
        $a->ask('nav', 'key');
    }

    public function s_nav(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $k = $this->key($in);
        $m = $a->db->one('SELECT * FROM messages WHERE id=?', [(int)($d['ids'][$d['i']] ?? 0)]);
        switch ($k) {
            case 'Q': $a->go('Messages', 'start'); return;
            case 'P': $d['i'] = max(0, $d['i'] - 1); break;
            case 'A': break;
            case 'R': if ($m) { $c = $a->db->one('SELECT * FROM conferences WHERE id=?', [(int)$m['conf_id']]); $this->compose($c, (int)$m['id'], $m); return; } break;
            case 'D':
                if ($m && $this->canDelete($m)) {
                    $a->db->q('DELETE FROM messages WHERE id=?', [(int)$m['id']]);
                    array_splice($d['ids'], $d['i'], 1);
                    if (!$d['ids']) { $a->go('Messages', 'start'); return; }
                    $d['i'] = min($d['i'], count($d['ids']) - 1);
                }
                break;
            default:
                if ($d['i'] + 1 >= count($d['ids'])) { $a->ln(); $a->ln(' |08End of messages.|07'); $a->pause('Messages', 'start'); return; }
                $d['i']++;
        }
        $a->go('Messages', 'show');
    }

    // --------------------------------------------------------------- writing
    public function s_comment(?string $in): void
    {
        $a = $this->a;
        $mail = $a->db->one('SELECT * FROM conferences WHERE is_mail=1 ORDER BY id LIMIT 1');
        $sys = $a->db->one('SELECT id, handle FROM users WHERE level>=? ORDER BY id LIMIT 1', [\NN\App::SYSOP]);
        if (!$mail || !$sys) { $a->go('Main', 'start'); return; }
        $a->S['d'] = ['w' => ['conf' => (int)$mail['id'], 'to_id' => (int)$sys['id'], 'to' => $sys['handle'], 'reply' => 0, 'back' => 'Main']];
        $a->ln(); $a->ln('|03 Comment to |15' . $this->e($sys['handle']));
        $a->w('|11 Subject|14: |07'); $a->ask('subj', 'line', ['max' => 60]);
    }

    private function compose(array $c, int $replyTo, ?array $orig = null): void
    {
        $a = $this->a; $d = &$this->d();
        if (!$a->allow('msg', self::MAX_POSTS_PER_HOUR, 3600, false)) { $a->ln(); $a->ln(' |12' . self::SLOW_DOWN . '|07'); $a->pause('Messages', 'start'); return; }
        $d['w'] = ['conf' => (int)$c['id'], 'to_id' => 0, 'to' => 'All', 'reply' => $replyTo, 'back' => 'Messages'];
        $a->ln();
        if ($orig) {
            $d['w']['to_id'] = (int)$orig['from_id']; $d['w']['to'] = $orig['from_name'];
            $d['w']['subj'] = mb_substr((str_starts_with(strtolower($orig['subject']), 're:') ? '' : 'Re: ') . $orig['subject'], 0, 60);
            $a->ln('|03 Replying to |15' . $this->e($orig['from_name']) . '|03 - |14' . $this->e($d['w']['subj']));
            $this->edit(); return;
        }
        $a->w('|11 To |03(' . ((int)$c['is_mail'] ? 'handle' : 'ENTER=All') . ')|14: |07'); $a->ask('to', 'line', ['max' => 20]);
    }
    public function s_to(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $t = trim((string)$in);
        $c = $a->db->one('SELECT * FROM conferences WHERE id=?', [(int)$d['w']['conf']]);
        if ($t === '' || strtolower($t) === 'all') {
            if ((int)$c['is_mail']) { $a->ln(' |12Private mail needs a recipient.|07'); $a->go('Messages', 'start'); return; }
        } else {
            $u = $a->db->one('SELECT id, handle FROM users WHERE handle_lc=?', [mb_strtolower($t)]);
            if (!$u) { $a->ln(' |12No such caller.|07'); $a->pause('Messages', 'start'); return; }
            $d['w']['to_id'] = (int)$u['id']; $d['w']['to'] = $u['handle'];
        }
        $a->w('|11 Subject|14: |07'); $a->ask('subj', 'line', ['max' => 60]);
    }
    public function s_subj(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $s = trim((string)$in);
        if ($s === '') { $a->ln(' |12Aborted.|07'); $a->go($d['w']['back'] ?? 'Main', 'start'); return; }
        $d['w']['subj'] = mb_substr($s, 0, 60);
        $this->edit();
    }
    private function edit(): void
    {
        $this->a->S['doing'] = 'Writing a message';
        $this->a->call('Editor', 'start', 'saved', ['title' => 'Enter your message']);
    }
    public function s_saved(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $w = $d['w'] ?? null; $text = $a->S['edited'] ?? null; unset($a->S['edited']);
        if ($w && $text !== null && !$a->allow('msg', self::MAX_POSTS_PER_HOUR, 3600)) { $a->ln(' |12' . self::SLOW_DOWN . ' Your message was not saved.|07'); $w = null; }
        if ($w && $text !== null) {
            $a->db->insert('messages', ['conf_id' => $w['conf'], 'from_id' => (int)$a->user['id'], 'from_name' => $a->user['handle'], 'to_id' => $w['to_id'],
                'to_name' => $w['to'], 'subject' => $w['subj'], 'body' => $text, 'reply_to' => $w['reply'], 'created_at' => $a->now]);
            $a->db->q('UPDATE users SET posts=posts+1 WHERE id=?', [(int)$a->user['id']]);
            $a->ln(' |10Message saved.|07');
        }
        unset($d['w']);
        if (!empty($d['ids'])) { $a->go('Messages', 'show'); return; }
        $a->pause($w['back'] ?? 'Messages', 'start');
    }
}
