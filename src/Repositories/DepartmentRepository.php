<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class DepartmentRepository
{
    public function __construct(private PDO $pdo) {}

    public function listActive(): array
    {
        $stmt = $this->pdo->query(
            "SELECT department_id, department_name, COALESCE(description,'') AS description
             FROM departments
             WHERE active = TRUE
             ORDER BY department_name"
        );
        return $stmt->fetchAll();
    }

    public function listAll(): array
    {
        $stmt = $this->pdo->query(
            "SELECT department_id, department_name, description, active, created_at
             FROM departments
             ORDER BY department_name"
        );
        return $stmt->fetchAll();
    }

    public function findById(int $departmentId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT department_id, department_name, description, active, created_at
             FROM departments
             WHERE department_id = :department_id"
        );
        $stmt->execute([':department_id' => $departmentId]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function create(string $departmentName, string $description = ''): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO departments (department_name, description)
             VALUES (:department_name, :description)
             RETURNING department_id"
        );
        $stmt->execute([
            ':department_name' => $departmentName,
            ':description'     => $description,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function update(int $departmentId, string $departmentName, string $description, bool $active): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE departments
             SET department_name = :department_name, description = :description, active = :active
             WHERE department_id = :department_id"
        );
        $stmt->bindValue(':department_id',   $departmentId,   PDO::PARAM_INT);
        $stmt->bindValue(':department_name', $departmentName, PDO::PARAM_STR);
        $stmt->bindValue(':description',     $description,    PDO::PARAM_STR);
        $stmt->bindValue(':active',          $active,         PDO::PARAM_BOOL);
        $stmt->execute();
    }

    public function delete(int $departmentId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM departments WHERE department_id = :department_id");
        $stmt->execute([':department_id' => $departmentId]);
    }

    public function getJobCodeIds(int $departmentId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT job_code_id FROM department_job_codes
             WHERE department_id = :department_id
             ORDER BY job_code_id"
        );
        $stmt->execute([':department_id' => $departmentId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'job_code_id'));
    }

    public function setJobCodes(int $departmentId, array $jobCodeIds): void
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM department_job_codes WHERE department_id = :department_id"
        );
        $stmt->execute([':department_id' => $departmentId]);

        if (empty($jobCodeIds)) {
            return;
        }

        $placeholders = [];
        $params = [':department_id' => $departmentId];
        foreach ($jobCodeIds as $i => $jobCodeId) {
            $placeholders[] = "(:department_id, :jc_{$i})";
            $params[":jc_{$i}"] = (int)$jobCodeId;
        }
        $sql = "INSERT INTO department_job_codes (department_id, job_code_id) VALUES "
             . implode(', ', $placeholders);
        $this->pdo->prepare($sql)->execute($params);
    }
}
