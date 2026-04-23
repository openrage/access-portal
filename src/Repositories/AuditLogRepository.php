<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AuditLogRepository
{
    public function __construct(private PDO $pdo) {}

    public function logAction(string $username, string $action, ?string $badgeNumber, array $details, string $ipAddress): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO hr_audit_log (username, action, badge_number, details, ip_address)
             VALUES (:username, :action, :badge_number, :details, :ip_address)"
        );
        $stmt->execute([
            ":username" => $username,
            ":action" => $action,
            ":badge_number" => $badgeNumber,
            ":details" => json_encode($details),
            ":ip_address" => $ipAddress,
        ]);
    }
}