#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$force = in_array('--force', $argv, true);

$db  = require __DIR__ . '/../config/database.php';
$pdo = App\Database\Connection::pdo($db);

$service = new App\Services\AlertService(
    $pdo,
    new App\Repositories\AlertRepository($pdo),
    new App\Repositories\AuditLogRepository($pdo)
);

if ($force) {
    // Temporarily override dedup_hours to 0 so all enabled rules fire
    // regardless of recent unacknowledged alerts.
    $service->setDedupHours(0);
}

$generated = $service->detect('cron');

$count = count($generated);
$ts    = date('Y-m-d H:i:s');

if ($count > 0) {
    echo "[{$ts}] Alert detection completed: {$count} new alert(s) generated (IDs: " . implode(', ', $generated) . ')' . PHP_EOL;
} else {
    echo "[{$ts}] Alert detection completed: no new alerts." . PHP_EOL;
}
