<?php
declare(strict_types=1);

spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'NN\\')) {
        $f = __DIR__ . '/' . str_replace('\\', '/', substr($c, 3)) . '.php';
        if (is_file($f)) require $f;
    }
});

/** Load config.php (path overridable with NN_CONFIG) and return [config, Db]. */
function nn_boot(?array $cfg = null): array
{
    if ($cfg === null) {
        // Production: nn1337bbs.config.php in any directory ABOVE the web root (the repo root is the web root),
        // e.g. the hosting account's home. Dev: ./config.php
        $root = dirname(__DIR__);
        $path = getenv('NN_CONFIG') ?: null;
        for ($d = dirname($root), $i = 0; !$path && $i < 4 && $d !== '/' && $d !== '.'; $d = dirname($d), $i++) {
            if (@is_file("$d/nn1337bbs.config.php")) $path = "$d/nn1337bbs.config.php";
        }
        $path ??= $root . '/config.php';
        if (!is_file($path)) throw new RuntimeException('Missing config (copy config.sample.php)');
        $cfg = require $path;
    }
    $cfg += ['name' => 'NN1337 BBS', 'sysop' => 'Sysop', 'storage' => dirname(__DIR__) . '/storage',
             'secure_cookie' => true, 'call_minutes' => 90, 'max_upload_kb' => 2048, 'url' => ''];
    $db = new NN\Db($cfg['db']);
    return [$cfg, $db];
}
