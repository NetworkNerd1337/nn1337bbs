<?php
declare(strict_types=1);
namespace NN;

/** One portable DDL for MySQL and SQLite. All timestamps are unix ints. Idempotent. */
final class Schema
{
    private const TABLES = [
        'users' => "id {PK}, handle VARCHAR(32) NOT NULL, handle_lc VARCHAR(32) NOT NULL UNIQUE, email VARCHAR(190) NOT NULL,
            location VARCHAR(40) NOT NULL DEFAULT '', pass_hash VARCHAR(255) NOT NULL, level INT NOT NULL DEFAULT 10,
            totp_secret VARCHAR(255) NOT NULL DEFAULT '', totp_enabled INT NOT NULL DEFAULT 0, totp_last_step INT NOT NULL DEFAULT 0,
            must_change_pass INT NOT NULL DEFAULT 0, locked INT NOT NULL DEFAULT 0, expert INT NOT NULL DEFAULT 0,
            created_at INT NOT NULL, last_on INT NOT NULL DEFAULT 0, calls INT NOT NULL DEFAULT 0, posts INT NOT NULL DEFAULT 0, time_day INT NOT NULL DEFAULT 0, time_used INT NOT NULL DEFAULT 0,
            uploads INT NOT NULL DEFAULT 0, downloads INT NOT NULL DEFAULT 0",
        'backup_codes' => "id {PK}, user_id INT NOT NULL, code_hash VARCHAR(255) NOT NULL, used_at INT NOT NULL DEFAULT 0",
        'sessions' => "id CHAR(64) NOT NULL PRIMARY KEY, user_id INT NOT NULL DEFAULT 0, node INT NOT NULL DEFAULT 1, state {TEXT} NOT NULL,
            created_at INT NOT NULL, last_active INT NOT NULL, ip VARCHAR(64) NOT NULL DEFAULT '', doing VARCHAR(40) NOT NULL DEFAULT ''",
        'login_attempts' => "id {PK}, akey VARCHAR(80) NOT NULL, at INT NOT NULL",
        'callers' => "id {PK}, user_id INT NOT NULL, handle VARCHAR(32) NOT NULL, location VARCHAR(40) NOT NULL DEFAULT '', node INT NOT NULL, at INT NOT NULL",
        'news' => "id {PK}, title VARCHAR(70) NOT NULL, body {TEXT} NOT NULL, author VARCHAR(32) NOT NULL, created_at INT NOT NULL",
        'bulletins' => "id {PK}, num INT NOT NULL, title VARCHAR(60) NOT NULL, body {TEXT} NOT NULL, updated_at INT NOT NULL",
        'conferences' => "id {PK}, name VARCHAR(40) NOT NULL, descr VARCHAR(70) NOT NULL DEFAULT '', min_level INT NOT NULL DEFAULT 10, is_mail INT NOT NULL DEFAULT 0",
        'messages' => "id {PK}, conf_id INT NOT NULL, from_id INT NOT NULL, from_name VARCHAR(32) NOT NULL, to_id INT NOT NULL DEFAULT 0,
            to_name VARCHAR(32) NOT NULL DEFAULT 'All', subject VARCHAR(60) NOT NULL, body {TEXT} NOT NULL, reply_to INT NOT NULL DEFAULT 0, created_at INT NOT NULL",
        'msg_ptrs' => "user_id INT NOT NULL, conf_id INT NOT NULL, last_read INT NOT NULL DEFAULT 0, PRIMARY KEY (user_id, conf_id)",
        'file_areas' => "id {PK}, name VARCHAR(40) NOT NULL, descr VARCHAR(70) NOT NULL DEFAULT '', min_level INT NOT NULL DEFAULT 10",
        'files' => "id {PK}, area_id INT NOT NULL, filename VARCHAR(64) NOT NULL, stored VARCHAR(80) NOT NULL, size INT NOT NULL, descr VARCHAR(120) NOT NULL DEFAULT '',
            uploader_id INT NOT NULL, uploader VARCHAR(32) NOT NULL, created_at INT NOT NULL, downloads INT NOT NULL DEFAULT 0, approved INT NOT NULL DEFAULT 0",
        'doors' => "id {PK}, slug VARCHAR(32) NOT NULL, name VARCHAR(50) NOT NULL, descr VARCHAR(120) NOT NULL DEFAULT '', version VARCHAR(16) NOT NULL DEFAULT '1.0',
            author VARCHAR(40) NOT NULL DEFAULT '', owner_id INT NOT NULL DEFAULT 0, enabled INT NOT NULL DEFAULT 1, dir VARCHAR(80) NOT NULL,
            installed_at INT NOT NULL, runs INT NOT NULL DEFAULT 0, shared INT NOT NULL DEFAULT 0",
        'door_state' => "door_id INT NOT NULL, user_id INT NOT NULL, data {TEXT} NOT NULL, updated_at INT NOT NULL, PRIMARY KEY (door_id, user_id)",
        'door_news' => "id {PK}, door_id INT NOT NULL, day INT NOT NULL, body VARCHAR(255) NOT NULL, created_at INT NOT NULL",
        'pages' => "id {PK}, from_id INT NOT NULL, handle VARCHAR(32) NOT NULL, node INT NOT NULL, reason VARCHAR(60) NOT NULL DEFAULT '', created_at INT NOT NULL, seen INT NOT NULL DEFAULT 0",
        'oneliners' => "id {PK}, user_id INT NOT NULL, handle VARCHAR(32) NOT NULL, body VARCHAR(70) NOT NULL, created_at INT NOT NULL",
    ];
    private const INDEXES = [
        'ix_msg_conf' => 'messages (conf_id, id)', 'ix_msg_to' => 'messages (to_id)', 'ix_files_area' => 'files (area_id)',
        'ix_attempts' => 'login_attempts (akey, at)', 'ix_doornews' => 'door_news (door_id, id)', 'ix_sess_active' => 'sessions (last_active)',
        'ix_backup_user' => 'backup_codes (user_id)', 'ix_doors_owner' => 'doors (owner_id)',
    ];

    public static function migrate(Db $db): void
    {
        $my = $db->driver === 'mysql';
        foreach (self::TABLES as $name => $cols) {
            $cols = strtr($cols, [
                '{PK}' => $my ? 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT',
                '{TEXT}' => $my ? 'MEDIUMTEXT' : 'TEXT',
            ]);
            $db->pdo->exec("CREATE TABLE IF NOT EXISTS $name ($cols)" . ($my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));
        }
        // Columns added after the first release: CREATE TABLE IF NOT EXISTS leaves an existing table alone.
        foreach (['doors' => ['shared' => 'INT NOT NULL DEFAULT 0'], 'users' => ['time_day' => 'INT NOT NULL DEFAULT 0', 'time_used' => 'INT NOT NULL DEFAULT 0']] as $table => $cols) {
            foreach ($cols as $col => $type) {
                try { $db->pdo->query("SELECT $col FROM $table LIMIT 1"); }
                catch (\PDOException) { $db->pdo->exec("ALTER TABLE $table ADD COLUMN $col $type"); }
            }
        }
        foreach (self::INDEXES as $ix => $on) {
            try { $db->pdo->exec("CREATE INDEX $ix ON $on"); } catch (\PDOException) { /* already exists */ }
        }
    }
}
