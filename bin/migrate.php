<?php
declare(strict_types=1);

require __DIR__ . "/../vendor/autoload.php";

use App\Database\Connection;

$db = require __DIR__ . "/../config/database.php";
$pdo = Connection::pdo($db);

// Ensure tracking table exists
$pdo->exec("
  CREATE TABLE IF NOT EXISTS schema_migrations (
    filename TEXT PRIMARY KEY,
    applied_at TIMESTAMPTZ NOT NULL DEFAULT now()
  )
");

$dir = __DIR__ . "/../migrations";
$files = glob($dir . "/*.sql");
sort($files);

foreach ($files as $file) {
    $name = basename($file);

    // Skip if already applied
    $chk = $pdo->prepare("SELECT 1 FROM schema_migrations WHERE filename = :f");
    $chk->execute([":f" => $name]);
    if ($chk->fetchColumn()) {
        echo "Skipping: {$name} (already applied)" . PHP_EOL;
        continue;
    }

    echo "Applying: {$name}" . PHP_EOL;

    $sql = file_get_contents($file);

    try {
        $pdo->beginTransaction();
        $pdo->exec($sql);

        $ins = $pdo->prepare("INSERT INTO schema_migrations(filename) VALUES (:f)");
        $ins->execute([":f" => $name]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo "FAILED: {$name}" . PHP_EOL;
        throw $e;
    }
}

$connectorFiles = glob(__DIR__ . "/../src/Connectors/*/migrations/*.sql");
if ($connectorFiles === false) {
    $connectorFiles = [];
}
sort($connectorFiles);
foreach ($connectorFiles as $file) {
    $connectorName = basename(dirname(dirname($file)));
    $name = "connectors/{$connectorName}/" . basename($file);

    $chk = $pdo->prepare("SELECT 1 FROM schema_migrations WHERE filename = :f");
    $chk->execute([":f" => $name]);
    if ($chk->fetchColumn()) {
        echo "Skipping: {$name} (already applied)" . PHP_EOL;
        continue;
    }

    echo "Applying: {$name}" . PHP_EOL;
    $sql = file_get_contents($file);

    try {
        $pdo->beginTransaction();
        $pdo->exec($sql);

        $ins = $pdo->prepare("INSERT INTO schema_migrations(filename) VALUES (:f)");
        $ins->execute([":f" => $name]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo "FAILED: {$name}" . PHP_EOL;
        throw $e;
    }
}

echo "Done." . PHP_EOL;
