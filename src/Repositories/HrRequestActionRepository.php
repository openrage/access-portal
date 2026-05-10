<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class HrRequestActionRepository
{
    public function __construct(private PDO $pdo) {}

    public function create(int $requestId, string $actor, string $actionType, string $notes): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO hr_request_actions (request_id, actor, action_type, notes)
            VALUES (:rid, :actor, :type, :notes)
            RETURNING action_id
        ");
        $stmt->execute([
            ':rid'   => $requestId,
            ':actor' => $actor,
            ':type'  => $actionType,
            ':notes' => ($notes !== '') ? $notes : null,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function listForRequest(int $requestId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT action_id, actor, action_type, notes, performed_at
            FROM hr_request_actions
            WHERE request_id = :rid
            ORDER BY performed_at ASC, action_id ASC
        ");
        $stmt->execute([':rid' => $requestId]);
        return $stmt->fetchAll();
    }
}
