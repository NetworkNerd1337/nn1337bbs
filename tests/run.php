#!/usr/bin/env php
<?php
// Run everything:  php tests/run.php          One file:  php tests/run.php door
// Against MySQL:   NN_TEST_DSN='mysql:host=127.0.0.1;dbname=nn_test;charset=utf8mb4' NN_TEST_USER=.. NN_TEST_PASS=.. php tests/run.php
require __DIR__ . '/lib.php';
$only = $argv[1] ?? null;
foreach (glob(__DIR__ . '/test_*.php') as $f) {
    $name = substr(basename($f, '.php'), 5);
    if ($only !== null && $only !== $name) continue;
    echo "== $name\n";
    try { (static function () use ($f) { require $f; })(); }
    catch (Throwable $e) { $GLOBALS['nn_fail']++; echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; }
}
echo "\n{$GLOBALS['nn_pass']} passed, {$GLOBALS['nn_fail']} failed\n";
exit($GLOBALS['nn_fail'] ? 1 : 0);
