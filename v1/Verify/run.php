<?php

declare(strict_types=1);

namespace Throughline\V1\Verify;

require __DIR__ . '/../../vendor/autoload.php';

$failures = (new StructuralChecks())->run();

if ($failures === []) {
    echo 'v1 structural checks: OK', PHP_EOL;
    exit(0);
}

foreach ($failures as $f) {
    echo 'FAIL: ', $f, PHP_EOL;
}
exit(1);
