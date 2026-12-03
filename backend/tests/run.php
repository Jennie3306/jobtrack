<?php

declare(strict_types=1);

/**
 * Tiny dependency-free test runner: loads every *Test.php file in this folder,
 * runs each public method whose name starts with "test" on a fresh instance,
 * and exits non-zero if anything fails (so it can be used in CI).
 *
 * Usage: php tests/run.php [filter]
 */

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/TestCase.php';

$filter = $argv[1] ?? null;
$passed = 0;
$failures = [];

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require_once $file;
    $class = 'Tests\\' . basename($file, '.php');
    foreach (get_class_methods($class) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        $name = basename($file, '.php') . '::' . $method;
        if ($filter !== null && !str_contains($name, $filter)) {
            continue;
        }
        try {
            $test = new $class();
            $test->setUp();
            $test->$method();
            $passed++;
            echo '.';
        } catch (\Throwable $e) {
            $failures[] = [$name, $e];
            echo 'F';
        }
    }
}

echo "\n\n";
foreach ($failures as [$name, $e]) {
    echo "FAIL $name\n  " . $e->getMessage() . "\n  at " . $e->getFile() . ':' . $e->getLine() . "\n\n";
}
$total = $passed + count($failures);
echo $failures === [] ? "OK ($total tests)\n" : 'FAILED (' . count($failures) . " of $total tests)\n";
exit($failures === [] ? 0 : 1);
