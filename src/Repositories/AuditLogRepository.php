<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AuditLogRepository
{
    public function __construct(private PDO $pdo) {}

    public function logAction(?string $username, string $action, ?string $badgeNumber, array $details, string $ipAddress): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO hr_audit_log (username, action, badge_number, details, ip_address)
             VALUES (:username, :action, :badge_number, :details, :ip_address)"
        );
        $stmt->execute([
            ":username" => $username ?? 'system',
            ":action" => $action,
            ":badge_number" => $badgeNumber,
            ":details" => json_encode($details),
            ":ip_address" => $ipAddress,
        ]);
    }

    public function getRecent(int $limit = 100): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, username, action, badge_number, details, ip_address, created_at
             FROM hr_audit_log
             ORDER BY created_at DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
