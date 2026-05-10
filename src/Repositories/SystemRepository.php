<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class SystemRepository
{
    public function __construct(private PDO $pdo) {}

    public function listActive(): array
    {
        $stmt = $this->pdo->query(
            "SELECT system_id, system_name, COALESCE(description,'') AS description
             FROM systems
             WHERE active = TRUE
             ORDER BY system_name"
        );
        return $stmt->fetchAll();
    }

    public function listAll(): array
    {
        $stmt = $this->pdo->query(
            "SELECT system_id, system_name, description, active, created_at
             FROM systems
             ORDER BY system_name"
        );
        return $stmt->fetchAll();
    }

    public function listAllWithLinkCount(): array
    {
        $stmt = $this->pdo->query(
            "SELECT s.system_id, s.system_name, s.description, s.active, s.created_at,
                    COUNT(jcs.job_code_id) AS link_count
             FROM systems s
             LEFT JOIN job_code_system jcs ON s.system_id = jcs.system_id
             GROUP BY s.system_id, s.system_name, s.description, s.active, s.created_at
             ORDER BY s.system_name"
        );
        return $stmt->fetchAll();
    }

    public function findById(int $systemId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT system_id, system_name, description, active, created_at
             FROM systems
             WHERE system_id = :system_id"
        );
        $stmt->execute([':system_id' => $systemId]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function create(string $systemName, string $description = ''): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO systems (system_name, description)
             VALUES (:system_name, :description)
             RETURNING system_id"
        );
        $stmt->execute([
            ':system_name' => $systemName,
            ':description' => $description,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function update(int $systemId, string $systemName, string $description, bool $active): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE systems
             SET system_name = :system_name, description = :description, active = :active
             WHERE system_id = :system_id"
        );
        $stmt->bindValue(':system_id', $systemId, PDO::PARAM_INT);
        $stmt->bindValue(':system_name', $systemName, PDO::PARAM_STR);
        $stmt->bindValue(':description', $description, PDO::PARAM_STR);
        $stmt->bindValue(':active', $active, PDO::PARAM_BOOL);
        $stmt->execute();
    }

    public function delete(int $systemId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM systems WHERE system_id = :system_id");
        $stmt->execute([':system_id' => $systemId]);
    }
}
