<?php
declare(strict_types=1);

namespace App\Database;

use PDO;

final class Connection
{
    public static function pdo(array $cfg): PDO
    {
        return new PDO($cfg["dsn"], $cfg["user"], $cfg["password"], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
}
