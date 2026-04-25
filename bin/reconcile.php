#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$db = require __DIR__ . '/../config/database.php';
$pdo = App\Database\Connection::pdo($db);

$service = new App\Services\ReconciliationService(
    $pdo,
    new App\Repositories\ConnectorImportRepository($pdo),
    new App\Repositories\PersonRepository($pdo),
    new App\Repositories\JobCodeRepository($pdo),
    new App\Repositories\ReconciliationResultRepository($pdo),
    new App\Repositories\ConnectorGroupSystemRepository($pdo),
    new App\Repositories\AuditLogRepository($pdo),
    new App\Repositories\PersonJobCodeRepository($pdo)
);

$connectorKey = $argv[1] ?? null;
$stats = $service->reconcile($connectorKey);

echo "Reconciliation completed: " . json_encode($stats) . PHP_EOL;