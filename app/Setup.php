<?php
declare(strict_types=1);
namespace NN;

use NN\Door\Package;

/**
 * Self-install / self-upgrade. api.php calls ensure() on every request; it does real work only when the
 * deployed code's VERSION differs from the stamp in storage - i.e. once after each `git push` deploy.
 */
final class Setup
{
    public static function version(): string
    {
        $root = dirname(__DIR__);
        $v = trim((string)@file_get_contents("$root/VERSION"));
        // Any change to the bundled doors or schema should also re-run setup, even if VERSION was not bumped.
        $m = 0;
        foreach (array_merge(glob("$root/doors/*/*") ?: [], glob("$root/doors/*/*/*") ?: [], ["$root/app/Schema.php", "$root/app/Door/Compiler.php"]) as $f) $m = max($m, (int)@filemtime($f), (int)@filesize($f));
        return $v . '.' . $m;
    }

    public static function ensure(array $cfg, Db $db): void
    {
        $stamp = rtrim($cfg['storage'], '/') . '/.installed';
        $v = self::version();
        if (@file_get_contents($stamp) === $v) return;
        // Requests that arrive together after a deploy must not all run setup: the first one does, the rest wait
        // for it and then find the stamp written.
        if (!is_dir(dirname($stamp))) @mkdir(dirname($stamp), 0700, true);
        $lock = @fopen($stamp . '.lock', 'c');
        if ($lock) flock($lock, LOCK_EX);
        try {
            clearstatcache();
            if (@file_get_contents($stamp) === $v) return;
            self::run($cfg, $db);
            @file_put_contents($stamp, $v, LOCK_EX);
        } finally {
            if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
        }
    }

    /** @return string[] log lines */
    public static function run(array $cfg, Db $db, ?string $sysopEmail = 'ryan@networknerd.com'): array
    {
        $log = [];
        $storage = rtrim($cfg['storage'], '/');
        foreach (['', '/tmp', '/files', '/doors'] as $d) if (!is_dir($storage . $d)) mkdir($storage . $d, 0700, true);
        Schema::migrate($db);
        $now = time();

        if (!$db->val('SELECT COUNT(*) FROM users')) {
            $pw = rtrim(strtr(base64_encode(random_bytes(15)), '+/', 'xy'), '=');
            $db->insert('users', ['handle' => $cfg['sysop'], 'handle_lc' => mb_strtolower($cfg['sysop']), 'email' => $sysopEmail, 'location' => 'The Console',
                'pass_hash' => password_hash($pw, PASSWORD_DEFAULT), 'level' => App::SYSOP, 'must_change_pass' => 1, 'created_at' => $now]);
            // One-time hand-off: readable only from the server's filesystem, above the web root. Delete after first logon.
            file_put_contents("$storage/INITIAL-SYSOP-PASSWORD.txt", "handle:   {$cfg['sysop']}\npassword: $pw\n\nYou must change this password and enrol an authenticator at first logon.\nDelete this file afterwards.\n");
            @chmod("$storage/INITIAL-SYSOP-PASSWORD.txt", 0600);
            $log[] = "created sysop account '{$cfg['sysop']}' (temporary password written to storage/INITIAL-SYSOP-PASSWORD.txt)";
        }
        if (!$db->val('SELECT COUNT(*) FROM conferences')) {
            $db->insert('conferences', ['name' => 'Private Mail', 'descr' => 'Caller-to-caller mail. Only you and the other party can read it.', 'min_level' => 0, 'is_mail' => 1]);
            $db->insert('conferences', ['name' => 'General Chatter', 'descr' => 'Anything goes (within reason).', 'min_level' => 10]);
            $db->insert('conferences', ['name' => 'Networking & Homelab', 'descr' => 'Routers, switches, packets and the labs they live in.', 'min_level' => 10]);
            $db->insert('conferences', ['name' => 'Retro Computing', 'descr' => 'BBSes, modems, DOS, and the good old days.', 'min_level' => 10]);
            $db->insert('conferences', ['name' => 'Door Developers', 'descr' => 'Writing doors for this board. Share tricks and bugs.', 'min_level' => 10]);
            $db->insert('conferences', ['name' => 'Sysop Only', 'descr' => 'Staff notes.', 'min_level' => App::SYSOP]);
        }
        if (!$db->val('SELECT COUNT(*) FROM file_areas')) {
            $db->insert('file_areas', ['name' => 'General Uploads', 'descr' => 'Text files, utilities and miscellany.', 'min_level' => 10]);
            $db->insert('file_areas', ['name' => 'ANSI Art', 'descr' => 'Screens, packs and logos.', 'min_level' => 10]);
            $db->insert('file_areas', ['name' => 'Door Packages', 'descr' => 'Doors written by callers for this board.', 'min_level' => 10]);
        }
        if (!$db->val('SELECT COUNT(*) FROM news')) {
            $db->insert('news', ['title' => 'The board is up!', 'author' => $cfg['sysop'], 'created_at' => $now,
                'body' => "Welcome to |15{$cfg['name']}|07 - a web-reachable BBS in the spirit of the boards of the early 90s.\n\nHit |14D|07 from the main menu for doors and try |12Legend of the Crimson Packet|07.\nWant to write your own door? It is just Markdown in a zip - see |14H|07 on the door menu."]);
        }
        if (!$db->val('SELECT COUNT(*) FROM bulletins')) {
            $db->insert('bulletins', ['num' => 1, 'title' => 'About this BBS', 'updated_at' => $now, 'body' => "{$cfg['name']} is run by {$cfg['sysop']}.\n\nIt is styled after TriBBS and friends: hot-key menus, message conferences, file areas, bulletins, a userlog and doors. Everything is text and 16-colour ANSI.\n\nThe one modern concession is security: every account needs an authenticator app (TOTP) as well as a password."]);
            $db->insert('bulletins', ['num' => 2, 'title' => 'Rules of the board', 'updated_at' => $now, 'body' => "1. Be excellent to each other.\n2. No spam, no harassment, nothing illegal.\n3. One account per caller.\n4. Uploads are reviewed by the sysop before they are listed.\n5. Have fun. That is what this was always about."]);
            $db->insert('bulletins', ['num' => 3, 'title' => 'Connecting with a real terminal', 'updated_at' => $now, 'body' => "The board lives on ordinary web hosting, so the only way in is HTTPS on port 443 - there is no telnet or dial-up port.\n\nYou can still use a real terminal: download the tiny Python client from\n  {$cfg['url']}/nn1337.py\nand run:  python3 nn1337.py\n\nIt speaks the same protocol as the web page and draws straight into your terminal emulator (80x25, UTF-8, ANSI colour)."]);
        }
        foreach (Package::syncBundled($db, $storage, dirname(__DIR__) . '/doors') as $slug => $res) $log[] = "door $slug: $res";
        return $log;
    }
}
