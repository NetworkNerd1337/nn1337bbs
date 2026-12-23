<?php
declare(strict_types=1);
namespace NN\Door;

use NN\Db;

/** Installs doors from a .zip upload or a source directory. Nothing is installed unless it compiles cleanly. */
final class Package
{
    public const MAX_USER_DOORS = 5;

    /** @return array{ok:bool, errors:string[], warnings:string[], door?:array} */
    public static function installZip(Db $db, string $storage, string $zipPath, int $ownerId): array
    {
        $fail = static fn(string $m) => ['ok' => false, 'errors' => [$m], 'warnings' => []];
        if (!class_exists(\ZipArchive::class)) return $fail('zip support is not available on this server');
        if (!is_file($zipPath)) return $fail('upload failed');
        if (filesize($zipPath) > Compiler::LIMITS['total_kb'] * 1024) return $fail('archive is larger than ' . Compiler::LIMITS['total_kb'] . ' KB');
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::RDONLY) !== true) return $fail('not a readable .zip archive');
        if ($zip->numFiles > Compiler::LIMITS['files'] + 20) return $fail('too many files in the archive');

        // Pass 1: look at every entry before writing anything (path traversal, zip bombs, odd types).
        $names = []; $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i); $n = $st['name'];
            if (str_ends_with($n, '/')) continue;
            if (str_starts_with($n, '__MACOSX/') || basename($n) === '.DS_Store') continue;
            if ($n === '' || $n[0] === '/' || str_contains($n, '\\') || str_contains($n, "\0") || preg_match('#(^|/)\.\.?(/|$)#', $n) || preg_match('/^[A-Za-z]:/', $n)) return $fail("unsafe path in archive: " . substr($n, 0, 60));
            if ($st['size'] > Compiler::LIMITS['file_kb'] * 1024) return $fail("$n is larger than " . Compiler::LIMITS['file_kb'] . ' KB');
            $total += $st['size'];
            if ($total > Compiler::LIMITS['total_kb'] * 1024) return $fail('archive expands to more than ' . Compiler::LIMITS['total_kb'] . ' KB');
            $names[$i] = $n;
        }
        if (!$names) return $fail('the archive is empty');
        // People often zip the folder rather than its contents: allow one wrapping directory.
        $prefix = '';
        if (!in_array('door.md', $names, true)) {
            $first = explode('/', reset($names))[0] . '/';
            foreach ($names as $n) if (!str_starts_with($n, $first)) { $first = null; break; }
            if ($first === null || !in_array($first . 'door.md', $names, true)) return $fail('door.md was not found at the top of the archive');
            $prefix = $first;
        }
        // Pass 2: extract by hand (never extractTo) with a hard byte cap per file.
        $tmp = rtrim($storage, '/') . '/tmp/door-' . bin2hex(random_bytes(8));
        mkdir($tmp, 0700, true);
        try {
            foreach ($names as $i => $n) {
                $rel = substr($n, strlen($prefix));
                $dest = "$tmp/$rel";
                if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0700, true);
                $in = $zip->getStream($zip->getNameIndex($i));
                if (!$in) return $fail("cannot read $n");
                $data = stream_get_contents($in, Compiler::LIMITS['file_kb'] * 1024 + 1); fclose($in);
                if (strlen($data) > Compiler::LIMITS['file_kb'] * 1024) return $fail("$n is too large");
                file_put_contents($dest, $data);
            }
            $zip->close();
            return self::installDir($db, $storage, $tmp, $ownerId);
        } finally { self::rm($tmp); }
    }

    public static function installDir(Db $db, string $storage, string $src, int $ownerId): array
    {
        $c = new Compiler();
        $compiled = $c->compile($src);
        if ($compiled === null) return ['ok' => false, 'errors' => $c->errors, 'warnings' => $c->warnings];
        $m = $compiled['manifest'];
        $old = $db->one('SELECT * FROM doors WHERE slug=? AND owner_id=?', [$m['id'], $ownerId]);
        if (!$old && $ownerId > 0 && (int)$db->val('SELECT COUNT(*) FROM doors WHERE owner_id=?', [$ownerId]) >= self::MAX_USER_DOORS) {
            return ['ok' => false, 'errors' => ['you already have ' . self::MAX_USER_DOORS . ' doors installed; delete one first'], 'warnings' => []];
        }
        $json = json_encode($compiled, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false || json_decode($json, true) === null) return ['ok' => false, 'errors' => ['the compiled door could not be stored (' . json_last_error_msg() . ')'], 'warnings' => $c->warnings];
        $dirName = $m['id'] . '-' . $ownerId . '-' . bin2hex(random_bytes(6));
        $dest = rtrim($storage, '/') . '/doors/' . $dirName;
        mkdir($dest, 0700, true);
        foreach (['door.md' => 'door.md'] + $compiled['art'] + $compiled['anims'] as $rel) {
            if (!is_dir(dirname("$dest/$rel"))) mkdir(dirname("$dest/$rel"), 0700, true);
            copy("$src/$rel", "$dest/$rel");
        }
        file_put_contents("$dest/compiled.json", $json);
        $row = ['name' => mb_substr($m['name'], 0, 50), 'descr' => $m['description'], 'version' => mb_substr($m['version'], 0, 16), 'author' => mb_substr($m['author'], 0, 40), 'dir' => $dirName, 'installed_at' => time()];
        if ($old) {
            $db->update('doors', $row, 'id=?', [(int)$old['id']]);
            self::rm(rtrim($storage, '/') . '/doors/' . basename($old['dir']));
            $id = (int)$old['id'];
        } else {
            $id = $db->insert('doors', $row + ['slug' => $m['id'], 'owner_id' => $ownerId, 'enabled' => 1]);
        }
        return ['ok' => true, 'errors' => [], 'warnings' => $c->warnings, 'door' => $db->one('SELECT * FROM doors WHERE id=?', [$id])];
    }

    /** (Re)install every door shipped in the repository's doors/ directory as a global door. Called on deploy. */
    public static function syncBundled(Db $db, string $storage, string $doorsDir): array
    {
        $report = [];
        foreach (glob(rtrim($doorsDir, '/') . '/*/door.md') ?: [] as $f) {
            $r = self::installDir($db, $storage, dirname($f), 0);
            $report[basename(dirname($f))] = $r['ok'] ? 'ok' : implode('; ', $r['errors']);
        }
        return $report;
    }

    public static function delete(Db $db, string $storage, array $door): void
    {
        $db->q('DELETE FROM door_state WHERE door_id=?', [(int)$door['id']]);
        $db->q('DELETE FROM door_news WHERE door_id=?', [(int)$door['id']]);
        $db->q('DELETE FROM doors WHERE id=?', [(int)$door['id']]);
        self::rm(rtrim($storage, '/') . '/doors/' . basename($door['dir']));
    }

    /** Zip a door source directory (used for the downloadable example). */
    public static function zipDir(string $src, string $zipPath): void
    {
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $zip->addFile($f->getPathname(), str_replace('\\', '/', substr($f->getPathname(), strlen(rtrim($src, '/')) + 1)));
        $zip->close();
    }

    public static function rm(string $dir): void
    {
        if (!is_dir($dir) || !str_contains($dir, '/')) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($dir);
    }
}
