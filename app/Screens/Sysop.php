<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;
use NN\App;
use NN\Door\Package;

final class Sysop extends Screen
{
    private const FILE_LIST = 60;   // rows shown by the delete-a-file list

    public function __construct(App $a)
    {
        parent::__construct($a);
        if (!$a->isSysop()) throw new \RuntimeException('sysop only');   // App::handle() never routes a non-sysop here; this is the backstop
    }
    private function askLine(string $label, string $step, int $max = 60): void { $this->a->w("|11 $label|14: |07"); $this->a->ask($step, 'line', ['max' => $max]); }
    private function back(string $msg = ''): void { if ($msg !== '') $this->a->ln(" $msg|07"); $this->a->pause('Sysop', 'start'); }

    public function s_start(?string $in): void
    {
        $a = $this->a; $a->S['d'] = [];
        $this->menu('Sysop Menu', ['U' => 'User Editor', 'L' => 'List Users', 'N' => 'Post News', 'K' => 'Kill a News Item', 'B' => 'Add / Edit / Delete Bulletin', 'C' => 'Message Conferences',
            'A' => 'File Areas', 'F' => 'Approve Uploaded Files', 'X' => 'Delete a File', 'D' => 'Door Manager', 'Q' => 'Quit to Main Menu'], 'Sysop Command');
        $a->raw("\r\x1b[K");
        $pending = (int)$a->db->val('SELECT COUNT(*) FROM files WHERE approved=0');
        $a->ln('|03 Users: |15' . $a->db->val('SELECT COUNT(*) FROM users') . '  |03Messages: |15' . $a->db->val('SELECT COUNT(*) FROM messages') . '  |03Calls: |15' . $a->db->val('SELECT COUNT(*) FROM callers') . '  |03Uploads waiting: ' . ($pending ? '|14' : '|15') . $pending . '|07');
        $this->cmdPrompt('Sysop Command', (int)$a->user['expert'] ? 'ULNKBCAFXDQ' : '');
        $a->ask('cmd', 'key');
    }

    public function s_cmd(?string $in): void
    {
        $a = $this->a; $k = $this->key($in); $a->ln($this->e($k));
        switch ($k) {
            case 'U': $this->askLine('Handle to edit', 'user', 20); break;
            case 'N': $this->askLine('News headline', 'ntitle', 60); break;
            case 'K':
                foreach ($a->db->all('SELECT id, title FROM news ORDER BY id DESC LIMIT 15') as $n) $a->ln('   |14' . Ansi::pad((string)$n['id'], 5) . '|07' . $this->e($n['title']));
                $this->askLine('News # to delete', 'nkill', 6); break;
            case 'B': $this->askLine('Bulletin number (1-99)', 'bnum', 2); break;
            case 'C': $this->groups('conferences'); break;
            case 'A': $this->groups('file_areas'); break;
            case 'L': $this->users(); break;
            case 'F': $this->files(); break;
            case 'X': $this->allFiles(); break;
            case 'D': $this->doors(); break;
            case 'Q': $a->go('Main', 'start'); break;
            default: $a->go('Sysop', 'start');
        }
    }

    // ----------------------------------------------------------------- users
    private function users(): void
    {
        $a = $this->a; $rows = $a->db->all('SELECT handle, level, location, calls, posts, created_at, last_on, locked FROM users ORDER BY handle_lc');
        $out = ['', '|03 ' . Ansi::pad('Handle', 22) . Ansi::pad('Level', 7) . Ansi::pad('From', 20) . Ansi::pad('Calls', 7) . Ansi::pad('Joined', 10) . 'Last on', '|08 ' . str_repeat('─', 76)];
        foreach ($rows as $u) {
            $out[] = ' ' . ((int)$u['locked'] ? '|12' : '|15') . Ansi::pad($this->e(mb_substr($u['handle'], 0, 21)), 22) . ((int)$u['level'] >= App::SYSOP ? '|14' : '|07') . Ansi::pad((string)$u['level'], 7)
                . '|07' . Ansi::pad($this->e(mb_substr($u['location'], 0, 19)), 20) . Ansi::pad((string)$u['calls'], 7) . '|08' . Ansi::pad(gmdate('y-m-d', (int)$u['created_at']), 10)
                . ((int)$u['last_on'] ? gmdate('y-m-d', (int)$u['last_on']) : 'never') . ((int)$u['locked'] ? ' |12LOCKED' : '');
        }
        $out[] = ''; $out[] = '|03 ' . count($rows) . ' registered user(s). |08U on the sysop menu edits one.';
        $a->pager($out, 'Sysop', 'start');
    }
    public function s_user(?string $in): void
    {
        $u = $this->a->db->one('SELECT * FROM users WHERE handle_lc=?', [mb_strtolower(trim((string)$in))]);
        if (!$u) { $this->back('|12No such user.'); return; }
        $this->showUser((int)$u['id']);
    }
    private function showUser(int $uid, string $msg = ''): void
    {
        $a = $this->a; $u = $a->db->one('SELECT * FROM users WHERE id=?', [$uid]);
        if (!$u) { $a->go('Sysop', 'start'); return; }
        $d = &$this->d(); $d['uid'] = $uid;
        $a->ln(); if ($msg !== '') { $a->ln(" $msg|07"); $a->ln(); }
        $a->ln('|03 Handle: |15' . $this->e($u['handle']) . '  |03Level: |15' . $u['level'] . '  |03MFA: |07' . ((int)$u['totp_enabled'] ? 'on' : 'OFF') . '  |03Locked: |07' . ((int)$u['locked'] ? '|12YES' : 'no'));
        $a->ln('|03 E-mail: |07' . $this->e($u['email']));
        $a->ln('|03 From:   |07' . $this->e($u['location']));
        $a->ln('|03 Calls: |07' . $u['calls'] . '  |03Posts: |07' . $u['posts'] . '  |03Joined: |07' . gmdate('Y-m-d', (int)$u['created_at']) . '  |03Last on: |07' . ((int)$u['last_on'] ? gmdate('Y-m-d H:i', (int)$u['last_on']) . ' UTC' : 'never'));
        $a->ln();
        $a->ln('|08 [|14H|08]|03andle  |08[|14E|08]|03-mail  |08[|14F|08]|03rom (city, state)  |08[|14L|08]|03evel  |08[|14K|08]|03 lock/unlock');
        $a->w('|08 [|14R|08]|03eset password  |08[|14M|08]|03 reset MFA  |08[|14D|08]|03elete account  |08[|14Q|08]|03uit|14: |07');
        $a->ask('ucmd', 'key');
    }
    public function s_uhandle(?string $in): void
    {
        $a = $this->a; $uid = (int)($this->d()['uid'] ?? 0); $h = trim(preg_replace('/\s+/', ' ', (string)$in));
        $u = $a->db->one('SELECT * FROM users WHERE id=?', [$uid]);
        if (!$u || $h === '' || $h === $u['handle']) { $this->showUser($uid, '|08Not changed.'); return; }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.\-]{1,19}$/', $h)) { $this->showUser($uid, '|12Handles are 2-20 characters: letters, digits, space, _ . -'); return; }
        if ($a->db->val('SELECT 1 FROM users WHERE handle_lc=? AND id<>?', [strtolower($h), $uid])) { $this->showUser($uid, '|12Another caller already has that handle.'); return; }
        $a->db->update('users', ['handle' => $h, 'handle_lc' => strtolower($h)], 'id=?', [$uid]);
        // the handle is copied onto what the caller wrote, so those copies follow the rename
        $a->db->update('messages', ['from_name' => $h], 'from_id=?', [$uid]);
        $a->db->update('messages', ['to_name' => $h], 'to_id=?', [$uid]);
        $a->db->update('files', ['uploader' => $h], 'uploader_id=?', [$uid]);
        $a->db->update('oneliners', ['handle' => $h], 'user_id=?', [$uid]);
        $a->db->update('callers', ['handle' => $h], 'user_id=?', [$uid]);
        $a->db->update('pages', ['handle' => $h], 'from_id=?', [$uid]);
        if ($uid === (int)$a->user['id']) $a->reloadUser();
        $this->showUser($uid, '|10Handle changed. The caller logs on with the new one from now on.');
    }
    public function s_udel(?string $in): void
    {
        $a = $this->a; $uid = (int)($this->d()['uid'] ?? 0); $u = $a->db->one('SELECT * FROM users WHERE id=?', [$uid]);
        if (!$u) { $a->go('Sysop', 'start'); return; }
        if ($uid === (int)$a->user['id'] || (int)$u['level'] >= App::SYSOP || mb_strtolower(trim((string)$in)) !== $u['handle_lc']) { $this->showUser($uid, '|08Nothing was deleted.'); return; }
        foreach ($a->db->all('SELECT * FROM doors WHERE owner_id=?', [$uid]) as $door) Package::delete($a->db, $a->storage(), $door);
        foreach ($a->db->all('SELECT id FROM conferences WHERE is_mail=1') as $c) $a->db->q('DELETE FROM messages WHERE conf_id=? AND (to_id=? OR from_id=?)', [(int)$c['id'], $uid, $uid]);
        $a->db->update('messages', ['from_id' => 0], 'from_id=?', [$uid]);
        $a->db->update('messages', ['to_id' => 0], 'to_id=?', [$uid]);
        $a->db->update('files', ['uploader_id' => 0], 'uploader_id=?', [$uid]);
        $a->db->update('oneliners', ['user_id' => 0], 'user_id=?', [$uid]);
        $a->db->update('callers', ['user_id' => 0], 'user_id=?', [$uid]);
        foreach (['door_state' => 'user_id', 'msg_ptrs' => 'user_id', 'backup_codes' => 'user_id', 'sessions' => 'user_id', 'pages' => 'from_id'] as $t => $col) $a->db->q("DELETE FROM $t WHERE $col=?", [$uid]);
        $a->db->q('DELETE FROM users WHERE id=?', [$uid]);
        $this->back('|10Account ' . $this->e($u['handle']) . ' deleted.');
    }
    public function s_uemail(?string $in): void
    {
        $a = $this->a; $uid = (int)($this->d()['uid'] ?? 0); $e = trim((string)$in);
        if ($e === '') { $this->showUser($uid, '|08Not changed.'); return; }
        if (strlen($e) > 120 || !filter_var($e, FILTER_VALIDATE_EMAIL)) { $this->showUser($uid, '|12That does not look like an e-mail address.'); return; }
        $a->db->update('users', ['email' => $e], 'id=?', [$uid]); $this->showUser($uid, '|10E-mail changed.');
    }
    public function s_uloc(?string $in): void
    {
        $a = $this->a; $uid = (int)($this->d()['uid'] ?? 0); $l = mb_substr(trim((string)$in), 0, 40);
        if ($l === '') { $this->showUser($uid, '|08Not changed.'); return; }
        $a->db->update('users', ['location' => $l], 'id=?', [$uid]); $this->showUser($uid, '|10Location changed.');
    }
    public function s_ucmd(?string $in): void
    {
        $a = $this->a; $k = $this->key($in); $a->ln($this->e($k)); $uid = (int)($this->d()['uid'] ?? 0);
        $u = $a->db->one('SELECT * FROM users WHERE id=?', [$uid]);
        if (!$u) { $a->go('Sysop', 'start'); return; }
        switch ($k) {
            case 'L': $this->askLine('New security level (10=user, 255=sysop)', 'ulevel', 3); return;
            case 'H': $this->askLine('New handle (ENTER to keep)', 'uhandle', 20); return;
            case 'D':
                if ($uid === (int)$a->user['id']) { $this->showUser($uid, '|12You cannot delete your own account.'); return; }
                if ((int)$u['level'] >= App::SYSOP) { $this->showUser($uid, '|12That is a sysop account. Lower its level first.'); return; }
                $a->ln(); $a->ln('|12 This removes the account, its private mail, game saves and any doors it uploaded.');
                $a->ln('|07 Public messages and uploaded files stay on the board under the old name.');
                $this->askLine('Type the handle again to delete it for good (ENTER to cancel)', 'udel', 20); return;
            case 'E': $this->askLine('New e-mail address (ENTER to keep)', 'uemail', 120); return;
            case 'F': $this->askLine('Calling from (ENTER to keep)', 'uloc', 40); return;
            case 'K':
                if ($uid === (int)$a->user['id']) { $this->back('|12You cannot lock yourself out.'); return; }
                $a->db->update('users', ['locked' => (int)$u['locked'] ? 0 : 1], 'id=?', [$uid]);
                $a->db->q('DELETE FROM sessions WHERE user_id=?', [$uid]);
                $this->back('|10' . ((int)$u['locked'] ? 'Unlocked.' : 'Locked and disconnected.')); return;
            case 'R':
                // Lower-case letters and digits that cannot be mistaken for one another (no l/1, o/0, i), in groups:
                // it is read off one screen and typed into another. 31^16 is about 79 bits.
                $abc = 'abcdefghjkmnpqrstuvwxyz23456789'; $tmp = '';
                for ($i = 0; $i < 16; $i++) $tmp .= ($i && $i % 4 === 0 ? '-' : '') . $abc[random_int(0, strlen($abc) - 1)];
                $a->db->update('users', ['pass_hash' => password_hash($tmp, PASSWORD_DEFAULT), 'must_change_pass' => 1], 'id=?', [$uid]);
                if ($uid !== (int)$a->user['id']) $a->db->q('DELETE FROM sessions WHERE user_id=?', [$uid]);
                $a->ln(); $a->ln('|10 Temporary password for |15' . $this->e($u['handle']) . '|10 (shown once):');
                $a->ln(); $a->ln('|15     ' . $tmp); $a->ln();
                $a->ln('|07 Type it exactly as shown, dashes included: lower-case letters and digits only.');
                $this->back('|07 The caller must choose a new password at the next logon.'); return;
            case 'M':
                if ($uid === (int)$a->user['id']) { $this->back('|12Use Your Settings to re-key your own authenticator.'); return; }
                $a->db->update('users', ['totp_enabled' => 0, 'totp_secret' => ''], 'id=?', [$uid]);
                $a->db->q('DELETE FROM backup_codes WHERE user_id=?', [$uid]);
                $a->db->q('DELETE FROM sessions WHERE user_id=?', [$uid]);
                $this->back('|10MFA cleared. The user must enrol a new authenticator at next logon.'); return;
        }
        $a->go('Sysop', 'start');
    }
    public function s_ulevel(?string $in): void
    {
        $a = $this->a; $uid = (int)($this->d()['uid'] ?? 0); $lv = max(0, min(255, (int)$in));
        if (trim((string)$in) === '' || ($uid === (int)$a->user['id'] && $lv < App::SYSOP)) { $this->back('|12Not changed.'); return; }
        $a->db->update('users', ['level' => $lv], 'id=?', [$uid]); $this->back('|10Level set to ' . $lv . '.');
    }

    // ------------------------------------------------------ news / bulletins
    public function s_ntitle(?string $in): void
    {
        $t = trim((string)$in);
        if ($t === '') { $this->a->go('Sysop', 'start'); return; }
        $d = &$this->d(); $d['title'] = mb_substr($t, 0, 60);
        $this->a->call('Editor', 'start', 'nsave', ['title' => 'News text (|NN colour codes allowed)']);
    }
    public function s_nsave(?string $in): void
    {
        $a = $this->a; $text = $a->S['edited'] ?? null; unset($a->S['edited']);
        if ($text !== null) { $a->db->insert('news', ['title' => $this->d()['title'], 'body' => $text, 'author' => $a->user['handle'], 'created_at' => $a->now]); $this->back('|10News posted.'); return; }
        $a->go('Sysop', 'start');
    }
    public function s_nkill(?string $in): void { $this->a->db->q('DELETE FROM news WHERE id=?', [(int)$in]); $this->a->go('Sysop', 'start'); }

    public function s_bnum(?string $in): void
    {
        $n = (int)$in;
        if ($n < 1 || $n > 99) { $this->a->go('Sysop', 'start'); return; }
        $d = &$this->d(); $d['num'] = $n;
        $this->askLine('Title (blank = delete this bulletin)', 'btitle', 56);
    }
    public function s_btitle(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $t = trim((string)$in);
        if ($t === '') { $a->db->q('DELETE FROM bulletins WHERE num=?', [(int)$d['num']]); $this->back('|10Bulletin removed.'); return; }
        $d['title'] = mb_substr($t, 0, 56);
        $a->call('Editor', 'start', 'bsave', ['title' => 'Bulletin text']);
    }
    public function s_bsave(?string $in): void
    {
        $a = $this->a; $d = $this->d(); $text = $a->S['edited'] ?? null; unset($a->S['edited']);
        if ($text !== null) {
            $a->db->q('DELETE FROM bulletins WHERE num=?', [(int)$d['num']]);
            $a->db->insert('bulletins', ['num' => (int)$d['num'], 'title' => $d['title'], 'body' => $text, 'updated_at' => $a->now]);
            $this->back('|10Bulletin saved.'); return;
        }
        $a->go('Sysop', 'start');
    }

    // ------------------------------------------------- conferences and areas
    /** One manager for both: $table is 'conferences' or 'file_areas'. */
    private function groups(string $table, string $msg = ''): void
    {
        $a = $this->a; $conf = $table === 'conferences'; $d = &$this->d(); $d = ['table' => $conf ? 'conferences' : 'file_areas'];
        $a->ln(); if ($msg !== '') { $a->ln(" $msg|07"); $a->ln(); }
        $a->ln('|03   ' . Ansi::pad('#', 5) . Ansi::pad('Name', 30) . Ansi::pad('Level', 7) . Ansi::pad($conf ? 'Msgs' : 'Files', 7) . 'Description');
        foreach ($a->db->all('SELECT * FROM ' . $d['table'] . ' ORDER BY id') as $g) {
            $n = (int)$a->db->val($conf ? 'SELECT COUNT(*) FROM messages WHERE conf_id=?' : 'SELECT COUNT(*) FROM files WHERE area_id=?', [(int)$g['id']]);
            $a->ln('   |14' . Ansi::pad((string)$g['id'], 5) . '|15' . Ansi::pad($this->e(mb_substr($g['name'], 0, 29)), 30) . '|07' . Ansi::pad((string)$g['min_level'], 7) . Ansi::pad((string)$n, 7)
                . '|03' . $this->e(mb_substr($conf && (int)$g['is_mail'] ? '(private mail) ' . $g['descr'] : $g['descr'], 0, 27)));
        }
        $a->ln();
        $a->ln('|07 Commands: |15A|07 add   |15E <#>|07 edit   |15D <#>|07 delete   |15ENTER|07 quit');
        $this->askLine($conf ? 'Conference manager' : 'File area manager', 'gcmd', 10);
    }
    public function s_gcmd(?string $in): void
    {
        $a = $this->a; $d = &$this->d(); $table = ($d['table'] ?? '') === 'file_areas' ? 'file_areas' : 'conferences'; $conf = $table === 'conferences';
        $c = strtoupper(trim((string)$in));
        if ($c === 'A') { $this->askLine($conf ? 'New conference name' : 'New file area name', $conf ? 'cname' : 'aname', 40); return; }
        if (!preg_match('/^([ED])\s*(\d+)$/', $c, $m)) { $a->go('Sysop', 'start'); return; }
        $g = $a->db->one("SELECT * FROM $table WHERE id=?", [(int)$m[2]]);
        if (!$g) { $this->groups($table, '|12Nothing has that number.'); return; }
        $d['gid'] = (int)$g['id'];
        if ($m[1] === 'E') { $this->askLine('Name (ENTER keeps "' . $this->e($g['name']) . '")', 'gename', 40); return; }
        if ($conf && (int)$g['is_mail']) { $this->groups($table, '|12The private mail conference cannot be deleted.'); return; }
        if ((int)$a->db->val($conf ? 'SELECT COUNT(*) FROM conferences WHERE is_mail=0' : 'SELECT COUNT(*) FROM file_areas') <= 1) { $this->groups($table, '|12That is the last one. Add another before deleting it.'); return; }
        $n = (int)$a->db->val($conf ? 'SELECT COUNT(*) FROM messages WHERE conf_id=?' : 'SELECT COUNT(*) FROM files WHERE area_id=?', [(int)$g['id']]);
        $a->w('|12 Delete |15' . $this->e($g['name']) . '|12 and the ' . $n . ($conf ? ' message(s)' : ' file(s)') . ' in it for good? |08(|14Y|08/|14N|08)|14: |07');
        $a->ask('gdel', 'key');
    }
    public function s_gdel(?string $in): void
    {
        $a = $this->a; $d = $this->d(); $table = ($d['table'] ?? '') === 'file_areas' ? 'file_areas' : 'conferences'; $conf = $table === 'conferences';
        $k = $this->key($in); $a->ln($this->e($k)); $id = (int)($d['gid'] ?? 0);
        $g = $a->db->one("SELECT * FROM $table WHERE id=?", [$id]);
        if ($k !== 'Y' || !$g || ($conf && (int)$g['is_mail'])) { $this->groups($table, '|08Nothing was deleted.'); return; }
        if ($conf) { $a->db->q('DELETE FROM messages WHERE conf_id=?', [$id]); $a->db->q('DELETE FROM msg_ptrs WHERE conf_id=?', [$id]); }
        else {
            foreach ($a->db->all('SELECT stored FROM files WHERE area_id=?', [$id]) as $f) @unlink($a->storage('files') . '/' . basename($f['stored']));
            $a->db->q('DELETE FROM files WHERE area_id=?', [$id]);
        }
        $a->db->q("DELETE FROM $table WHERE id=?", [$id]);
        $this->groups($table, '|10Deleted ' . $this->e($g['name']) . '.');
    }
    public function s_gename(?string $in): void
    {
        $d = &$this->d(); $t = mb_substr(trim((string)$in), 0, 40); if ($t !== '') $d['name'] = $t;
        $this->askLine('Description (ENTER keeps it, - clears it)', 'gedesc', 70);
    }
    public function s_gedesc(?string $in): void
    {
        $d = &$this->d(); $t = mb_substr(trim((string)$in), 0, 70); if ($t !== '') $d['descr'] = $t === '-' ? '' : $t;
        $this->askLine('Minimum security level (ENTER keeps it)', 'gelevel', 3);
    }
    public function s_gelevel(?string $in): void
    {
        $a = $this->a; $d = $this->d(); $table = ($d['table'] ?? '') === 'file_areas' ? 'file_areas' : 'conferences';
        $set = array_intersect_key($d, ['name' => 1, 'descr' => 1]);
        if (trim((string)$in) !== '') $set['min_level'] = max(0, min(255, (int)$in));
        if ($set) $a->db->update($table, $set, 'id=?', [(int)($d['gid'] ?? 0)]);
        $this->groups($table, $set ? '|10Saved.' : '|08Not changed.');
    }
    public function s_cname(?string $in): void { $this->named($in, 'conferences'); }
    public function s_aname(?string $in): void { $this->named($in, 'file_areas'); }
    private function named(?string $in, string $table): void
    {
        $t = trim((string)$in);
        if ($t === '') { $this->groups($table); return; }
        $d = &$this->d(); $d['name'] = mb_substr($t, 0, 40); $d['table'] = $table;
        $this->askLine('Description', 'ndesc', 70);
    }
    public function s_ndesc(?string $in): void
    {
        $d = &$this->d(); $d['descr'] = mb_substr(trim((string)$in), 0, 70);
        $this->askLine('Minimum security level (ENTER=10)', 'nlevel', 3);
    }
    public function s_nlevel(?string $in): void
    {
        $d = $this->d(); $table = ($d['table'] ?? '') === 'file_areas' ? 'file_areas' : 'conferences';
        $this->a->db->insert($table, ['name' => $d['name'], 'descr' => $d['descr'], 'min_level' => trim((string)$in) === '' ? 10 : max(0, min(255, (int)$in))]);
        $this->groups($table, '|10Created.');
    }

    // ----------------------------------------------------------------- files
    private function files(): void
    {
        $a = $this->a; $rows = $a->db->all('SELECT * FROM files WHERE approved=0 ORDER BY id');
        if (!$rows) { $this->back('|08No uploads are waiting.'); return; }
        $a->ln();
        foreach ($rows as $f) $a->ln('   |14' . Ansi::pad((string)$f['id'], 5) . '|11' . Ansi::pad($this->e($f['filename']), 26) . '|07' . Ansi::pad(Files::size((int)$f['size']), 7) . '|03' . Ansi::pad($this->e($f['uploader']), 16) . '|07' . $this->e(mb_substr($f['descr'], 0, 22)));
        $a->ln(); $this->askLine('File # to approve, or -# to delete it', 'fact', 8);
    }
    public function s_fact(?string $in): void
    {
        $a = $this->a; $n = (int)$in; $f = $a->db->one('SELECT * FROM files WHERE id=? AND approved=0', [abs($n)]);
        if (!$f) { $a->go('Sysop', 'start'); return; }
        if ($n > 0) $a->db->update('files', ['approved' => 1], 'id=?', [(int)$f['id']]);
        else { @unlink($a->storage('files') . '/' . basename($f['stored'])); $a->db->q('DELETE FROM files WHERE id=?', [(int)$f['id']]); }
        $this->files();
    }

    /** Every file on the board, newest first, so the sysop can remove one after it was approved. */
    private function allFiles(string $msg = ''): void
    {
        $a = $this->a;
        $rows = $a->db->all('SELECT f.*, fa.name AS area FROM files f LEFT JOIN file_areas fa ON fa.id=f.area_id ORDER BY f.id DESC LIMIT ?', [self::FILE_LIST]);
        if ($msg !== '') $a->ln(" $msg|07");
        if (!$rows) { $this->back('|08There are no files on the board.'); return; }
        $a->ln();
        $a->ln('|03   ' . Ansi::pad('#', 5) . Ansi::pad('File', 25) . Ansi::pad('Size', 6) . Ansi::pad('Uploader', 15) . Ansi::pad('Area', 16) . Ansi::pad('Date', 9) . 'State');
        foreach ($rows as $f) {
            $a->ln('   |14' . Ansi::pad((string)$f['id'], 5) . '|11' . Ansi::pad($this->e(mb_substr($f['filename'], 0, 24)), 25) . '|07' . Ansi::pad(Files::size((int)$f['size']), 6)
                . '|03' . Ansi::pad($this->e(mb_substr($f['uploader'], 0, 14)), 15) . '|07' . Ansi::pad($this->e(mb_substr((string)$f['area'], 0, 15)), 16)
                . '|08' . Ansi::pad(gmdate('y-m-d', (int)$f['created_at']), 9) . ((int)$f['approved'] ? '|10live' : '|14waiting'));
        }
        $total = (int)$a->db->val('SELECT COUNT(*) FROM files');
        if ($total > count($rows)) $a->ln('|08   Showing the newest ' . count($rows) . ' of ' . $total . '. An older file can still be deleted by its number.');
        $a->ln(); $this->askLine('File # to delete (ENTER to quit)', 'fdel', 8);
    }
    public function s_fdel(?string $in): void
    {
        $a = $this->a; $f = $a->db->one('SELECT * FROM files WHERE id=?', [(int)$in]);
        if (trim((string)$in) === '') { $a->go('Sysop', 'start'); return; }
        if (!$f) { $this->allFiles('|12No file has that number.'); return; }
        $d = &$this->d(); $d['fid'] = (int)$f['id'];
        $a->w('|12 Delete |15' . $this->e($f['filename']) . '|12 uploaded by |15' . $this->e($f['uploader']) . '|12 for good? |08(|14Y|08/|14N|08)|14: |07');
        $a->ask('fdelok', 'key');
    }
    public function s_fdelok(?string $in): void
    {
        $a = $this->a; $k = $this->key($in); $a->ln($this->e($k));
        $f = $a->db->one('SELECT * FROM files WHERE id=?', [(int)($this->d()['fid'] ?? 0)]);
        if ($k !== 'Y' || !$f) { $this->allFiles('|08Nothing was deleted.'); return; }
        @unlink($a->storage('files') . '/' . basename($f['stored']));
        $a->db->q('DELETE FROM files WHERE id=?', [(int)$f['id']]);
        $this->allFiles('|10Deleted ' . $this->e($f['filename']) . '.');
    }

    // ----------------------------------------------------------------- doors
    private function doors(): void
    {
        $a = $this->a; $a->ln();
        $a->ln('|03   ' . Ansi::pad('ID', 5) . Ansi::pad('Name', 34) . Ansi::pad('Ver', 8) . Ansi::pad('Owner', 16) . Ansi::pad('Runs', 6) . 'On  Shared');
        foreach ($a->db->all('SELECT d.*, u.handle FROM doors d LEFT JOIN users u ON u.id=d.owner_id ORDER BY d.owner_id, d.id') as $d) {
            $a->ln('   |14' . Ansi::pad((string)$d['id'], 5) . '|15' . Ansi::pad($this->e($d['name']), 34) . '|07' . Ansi::pad($this->e($d['version']), 8) . '|03' . Ansi::pad((int)$d['owner_id'] ? $this->e($d['handle']) : 'GLOBAL', 16) . '|07' . Ansi::pad((string)$d['runs'], 6) . ((int)$d['enabled'] ? '|10yes ' : '|12no  ') . ((int)$d['owner_id'] ? ((int)$d['shared'] ? '|10yes' : '|08no') : '|08-'));
        }
        $a->ln();
        $a->ln('|07 Commands: |15G|07 install/upgrade a GLOBAL door from a .zip   |15T <id>|07 toggle on/off   |15D <id>|07 delete');
        $a->ln('|08 A caller\'s shared door that is switched off is hidden from everyone but its owner.');
        $this->askLine('Door manager', 'dcmd', 10);
    }
    public function s_dcmd(?string $in): void
    {
        $a = $this->a; $c = strtoupper(trim((string)$in));
        if ($c === 'G') { $a->w('|15 Choose the door .zip |03(ENTER to cancel)|14: |07'); $a->ask('dup', 'upload', ['max_kb' => 2048, 'accept' => '.zip']); return; }
        if (preg_match('/^([TD])\s*(\d+)$/', $c, $m) && ($door = $a->db->one('SELECT * FROM doors WHERE id=?', [(int)$m[2]]))) {
            if ($m[1] === 'T') $a->db->update('doors', ['enabled' => (int)$door['enabled'] ? 0 : 1], 'id=?', [(int)$door['id']]);
            else Package::delete($a->db, $a->storage(), $door);
            $this->doors(); return;
        }
        $a->go('Sysop', 'start');
    }
    public function s_dup(?string $in): void
    {
        $a = $this->a; $up = $a->upload;
        if (!$up) { $a->go('Sysop', 'start'); return; }
        $r = Package::installZip($a->db, $a->storage(), $up['tmp'], 0);
        @unlink($up['tmp']);
        $a->pager(Doors::report($r), 'Sysop', 'start');
    }
}
