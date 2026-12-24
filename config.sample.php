<?php
// Server: save as nn1337bbs.config.php in a directory ABOVE public_html (e.g. the account home), outside Git.
// Local dev: save as ./config.php (git-ignored).
return [
    'name'      => 'NN1337 BBS',
    'sysop'     => 'Sysop',              // handle of the default sysop account created on first run
    'url'       => 'https://nn1337bbs.ryanthomashuff.com',
    // MySQL on Hostinger: host is always 127.0.0.1 from the deployed app.
    'db'        => ['dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=CHANGE_ME;charset=utf8mb4', 'user' => 'CHANGE_ME', 'pass' => 'CHANGE_ME'],
    // Local development alternative:
    // 'db'     => ['dsn' => 'sqlite:' . __DIR__ . '/storage/dev.sqlite'],
    // 32 random bytes, base64. Encrypts TOTP secrets at rest. Generate: php -r 'echo base64_encode(random_bytes(32));'
    'app_key'   => 'CHANGE_ME',
    'storage'   => __DIR__ . '/storage',   // server: __DIR__ . '/nn1337bbs-storage' (next to the config, above public_html)
    'secure_cookie' => true,       // false only for http://localhost development
    'call_minutes'  => 90,         // minutes a caller may spend on the board per UTC day (sysop exempt)
    'max_upload_kb' => 2048,       // file-area uploads
];
