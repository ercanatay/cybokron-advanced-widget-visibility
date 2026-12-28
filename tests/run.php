<?php
/**
 * Regression tests. Run with: php tests/run.php
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/bootstrap.php';

$tests = [];
function test($name, callable $callback) {
    $GLOBALS['tests'][$name] = $callback;
}
function same($expected, $actual, $message = '') {
    if ($expected !== $actual) {
        throw new Exception(trim($message . ' expected ' . json_encode($expected) . ', got ' . json_encode($actual)));
    }
}

foreach (['class-widget-data', 'class-visibility-admin', 'class-visibility-frontend', 'class-admin-page'] as $file) {
    if (is_file(PLUGIN_ROOT . "/includes/$file.php")) {
        require_once PLUGIN_ROOT . "/includes/$file.php";
    }
}

foreach (glob(__DIR__ . '/test-*.php') as $file) {
    require $file;
}

$failed = 0;
foreach ($tests as $name => $callback) {
    reset_wp();
    try {
        $callback();
        echo "ok    $name\n";
    } catch (Throwable $error) {
        $failed++;
        echo "FAIL  $name\n      " . $error->getMessage() . "\n";
    }
}

printf("\n%d tests, %d failed (PHP %s)\n", count($tests), $failed, PHP_VERSION);
exit($failed ? 1 : 0);
