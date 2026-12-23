#!/usr/bin/env php
<?php
// Validate a door source directory exactly as the BBS would:  php bin/door-lint.php doors/locp
require dirname(__DIR__) . '/app/bootstrap.php';
$dir = $argv[1] ?? '';
if (!is_dir($dir)) { fwrite(STDERR, "usage: php bin/door-lint.php <door directory>\n"); exit(2); }
$c = new NN\Door\Compiler();
$out = $c->compile($dir);
foreach ($c->warnings as $w) echo "warning: $w\n";
foreach ($c->errors as $e) echo "error:   $e\n";
if ($out === null) exit(1);
echo "OK: {$out['manifest']['name']} v{$out['manifest']['version']} - " . count($out['scenes']) . ' scenes, ' . array_sum(array_map('count', $out['scenes'])) . " instructions\n";
