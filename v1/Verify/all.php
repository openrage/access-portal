<?php

declare(strict_types=1);

namespace Throughline\V1\Verify;

use ErrorException;
use Throwable;

// --- Phase 1: environment guards ---

$autoloadFile = __DIR__ . '/../../vendor/autoload.php';
if (!is_file($autoloadFile)) {
    fwrite(STDERR, 'FAIL: vendor/autoload.php missing — run composer dump-autoload -o' . PHP_EOL);
    exit(2);
}

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, 'FAIL: v1 verify must run under CLI SAPI' . PHP_EOL);
    exit(2);
}

require $autoloadFile;

error_reporting(E_ALL);
ini_set('display_errors', '1');

// Convert warnings/notices/deprecations to exceptions for the duration
// of this script. Restored before the script returns.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// --- Phase 2: run both suites, isolated, in fixed order ---

$results = [];

try {
    $results['structural'] = (new \Throughline\V1\Verify\StructuralChecks())->run();
} catch (Throwable $e) {
    $results['structural'] = [
        sprintf('harness threw %s: %s', get_class($e), $e->getMessage()),
    ];
}

try {
    $results['behavioral'] = (new \Throughline\V1\Verify\BehavioralChecks())->run();
} catch (Throwable $e) {
    $results['behavioral'] = [
        sprintf('harness threw %s: %s', get_class($e), $e->getMessage()),
    ];
}

restore_error_handler();

// --- Phase 3: report and exit ---

$total = 0;
foreach ($results as $failures) {
    $total += count($failures);
}

if ($total === 0) {
    echo 'v1 structural checks: OK' . PHP_EOL;
    echo 'v1 behavioral checks: OK' . PHP_EOL;
    echo 'v1 verify: ALL OK' . PHP_EOL;
    exit(0);
}

foreach ($results as $suite => $failures) {
    if (count($failures) === 0) {
        echo sprintf('v1 %s checks: OK', $suite) . PHP_EOL;
        continue;
    }
    foreach ($failures as $f) {
        echo sprintf('FAIL: [%s] %s', $suite, $f) . PHP_EOL;
    }
}
echo sprintf('v1 verify: FAILURES=%d', $total) . PHP_EOL;
exit(1);
