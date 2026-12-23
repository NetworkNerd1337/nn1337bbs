<?php
declare(strict_types=1);
namespace NN\Screens;

use NN\Ansi;

/** File areas. Uploads are stored outside the web root under a random name and wait for sysop approval. */
final class Files extends Screen
{
    private function areas(): array { return $this->a->db->all('SELECT * FROM file_areas WHERE min_level<=? ORDER BY id', [$this->a->level()]); }
    private function area(): ?array
    {
        $areas = $this->areas();
        foreach ($areas as $x) if ((int)$x['id'] === (int)($this->a->S['farea'] ?? 0)) return $x;
        if ($areas) $this->a->S['farea'] = (int)$areas[0]['id'];
        return $areas[0] ?? null;
    }
    public static function size(int $b): string { return $b >= 1048576 ? round($b / 1048576, 1) . 'M' : ($b >= 1024 ? round($b / 1024) . 'K' : $b . 'B'); }

    public function s_start(?string $in): void
    {
        $a = $this->a; $c = $this->area(); $a->S['d'] = [];
        if (!$c) { $a->ln(' |12No file areas are available.|07'); $a->pause('Main', 'start'); return; }
        $this->menu('File Menu', ['A' => 'Area Change', 'L' => 'List Files', 'D' => 'Download a File', 'U' => 'Upload a File', 'Q' => 'Quit to Main Menu'], 'File Command');
        $a->raw("\r\x1b[K");
        $a->ln('|03 File area: |15' . $this->e($c['name']) . ' |08- |07' . $this->e($c['descr']));
        $this->cmdPrompt('File Command', (int)$a->user['expert'] ? 'ALDUQ' : '');
        $a->ask('cmd', 'key');
    }

    public function s_cmd(?string $in): void
    {
        $a = $this->a; $k = $this->key($in); $c = $this->area();
        $a->ln($this->e($k));
        switch ($k) {
            case 'A':
                $a->ln();
                foreach ($this->areas() as $x) $a->ln('   |08[|14' . str_pad((string)$x['id'], 2, ' ', STR_PAD_LEFT) . '|08] |11' . Ansi::pad($this->e($x['name']), 26) . '|07' . $this->e($x['descr']));
                $a->ln(); $a->w('|15 File area #|14: |07'); $a->ask('area', 'line', ['max' => 4]); break;
            case 'L':
                $rows = $a->db->all('SELECT * FROM files WHERE area_id=? AND (approved=1 OR ?=1) ORDER BY id', [(int)$c['id'], $a->isSysop() ? 1 : 0]);
                $lines = ['', '|03 ' . Ansi::pad('#', 5) . Ansi::pad('Filename', 26) . Ansi::pad('Size', 7) . Ansi::pad('Date', 10) . Ansi::pad('DLs', 5) . 'Description', '|01 ' . str_repeat('─', 76)];
                foreach ($rows as $f) {
                    $lines[] = ' |14' . Ansi::pad((string)$f['id'], 5) . '|11' . Ansi::pad($this->e($f['filename']), 26) . '|07' . Ansi::pad(self::size((int)$f['size']), 7)
                        . '|08' . Ansi::pad($a->date((int)$f['created_at'], 'm-d-y'), 10) . '|07' . Ansi::pad((string)$f['downloads'], 5) . ((int)$f['approved'] ? '|03' : '|12[unapproved] |03') . $this->e(mb_substr($f['descr'], 0, 30));
                }
                if (!$rows) $lines[] = '|08   This area is empty.';
                $a->pager($lines, 'Files', 'start'); break;
            case 'D': $a->w('|15 File # to download|14: |07'); $a->ask('dl', 'line', ['max' => 8]); break;
            case 'U':
                $a->ln(' |07Maximum size |15' . (int)$a->cfg['max_upload_kb'] . 'K|07. Uploads are checked by the sysop before they are listed.');
                $a->w('|15 Choose a file to send |03(ENTER to cancel)|14: |07');
                $a->ask('recv', 'upload', ['max_kb' => (int)$a->cfg['max_upload_kb']]); break;
            case 'Q': $a->go('Main', 'start'); break;
            default: $a->go('Files', 'start');
        }
    }

    public function s_area(?string $in): void
    {
        foreach ($this->areas() as $x) if ((int)$x['id'] === (int)$in) $this->a->S['farea'] = (int)$x['id'];
        $this->a->go('Files', 'start');
    }

    public function s_dl(?string $in): void
    {
        $a = $this->a; $ids = array_map('intval', array_column($this->areas(), 'id'));
        $f = $a->db->one('SELECT * FROM files WHERE id=?', [(int)$in]);
        if (!$f || !in_array((int)$f['area_id'], $ids, true) || (!(int)$f['approved'] && !$a->isSysop())) { $a->ln(' |12No such file.|07'); $a->pause('Files', 'start'); return; }
        $a->download = ['url' => 'api.php?dl=' . (int)$f['id'], 'name' => $f['filename']];
        $a->ln(' |10Sending |15' . $this->e($f['filename']) . '|10 (' . self::size((int)$f['size']) . ') ...|07');
        $a->pause('Files', 'start');
    }

    public function s_recv(?string $in): void
    {
        $a = $this->a; $up = $a->upload; $c = $this->area();
        if (!$up || !$c) { $a->ln(' |08Upload cancelled.|07'); $a->go('Files', 'start'); return; }
        $name = substr(preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string)$up['name'])), -64);
        if ($name === '' || $name[0] === '.' || (int)$up['size'] > (int)$a->cfg['max_upload_kb'] * 1024 || (int)$up['size'] < 1) {
            @unlink($up['tmp']); $a->ln(' |12That file was rejected (bad name or too large).|07'); $a->pause('Files', 'start'); return;
        }
        $stored = bin2hex(random_bytes(16));
        if (!@rename($up['tmp'], $a->storage('files') . '/' . $stored)) { $a->ln(' |12Could not store the file.|07'); $a->pause('Files', 'start'); return; }
        $d = &$this->d(); $d['up'] = ['name' => $name, 'stored' => $stored, 'size' => (int)$up['size'], 'area' => (int)$c['id']];
        $a->ln(' |10Received |15' . $this->e($name) . '|10.|07');
        $a->w('|11 One-line description|14: |07'); $a->ask('desc', 'line', ['max' => 100]);
    }
    public function s_desc(?string $in): void
    {
        $a = $this->a; $u = $this->d()['up'] ?? null;
        if ($u) {
            $a->db->insert('files', ['area_id' => $u['area'], 'filename' => $u['name'], 'stored' => $u['stored'], 'size' => $u['size'], 'descr' => mb_substr(trim((string)$in), 0, 100),
                'uploader_id' => (int)$a->user['id'], 'uploader' => $a->user['handle'], 'created_at' => $a->now, 'approved' => $a->isSysop() ? 1 : 0]);
            $a->db->q('UPDATE users SET uploads=uploads+1 WHERE id=?', [(int)$a->user['id']]);
            $a->ln(' |10Thanks for the upload!' . ($a->isSysop() ? '' : ' It will appear once the sysop approves it.') . '|07');
        }
        $a->pause('Files', 'start');
    }
}
