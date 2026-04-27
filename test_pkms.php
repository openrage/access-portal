<?php
error_log("=== STANDALONE PKMS TEST START ===");

$dsn = 'sqlsrv:Server=10.65.211.10,49664;Database=PKMS_Prod;TrustServerCertificate=1;Encrypt=false;LoginTimeout=8';
$user = 'kcc-portal';
$pass = 'No1knowsit';   // ← change this

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ]);

    echo "SUCCESS! Connected.\n";
    echo "Driver used: " . $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . "\n";
    $pdo->query('SELECT 1');
} catch (Throwable $e) {
    echo "FAILED: " . $e->getMessage() . "\n";
}

error_log("=== STANDALONE TEST END ===");
