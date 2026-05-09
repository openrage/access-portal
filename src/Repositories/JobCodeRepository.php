<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class JobCodeRepository
{
    public function __construct(private PDO $pdo) {}

    public function listActive(): array
    {
        $stmt = $this->pdo->query(
            "SELECT job_code_id, job_code, COALESCE(description,'') AS description, is_management
             FROM job_codes
             WHERE active = TRUE
             ORDER BY job_code"
        );
        return $stmt->fetchAll();
    }

    public function listAll(): array
    {
        $stmt = $this->pdo->query(
            "SELECT job_code_id, job_code, description, active, is_management, created_at
             FROM job_codes
             ORDER BY job_code"
        );
        return $stmt->fetchAll();
    }

    public function findById(int $jobCodeId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT job_code_id, job_code, description, active, is_management, created_at
             FROM job_codes
             WHERE job_code_id = :job_code_id"
        );
        $stmt->execute([':job_code_id' => $jobCodeId]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function create(string $jobCode, string $description = '', bool $isManagement = false): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO job_codes (job_code, description, is_management)
             VALUES (:job_code, :description, :is_management)
             RETURNING job_code_id"
        );
        $stmt->bindValue(':job_code',      $jobCode,      PDO::PARAM_STR);
        $stmt->bindValue(':description',   $description,  PDO::PARAM_STR);
        $stmt->bindValue(':is_management', $isManagement, PDO::PARAM_BOOL);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public function update(int $jobCodeId, string $jobCode, string $description, bool $active, bool $isManagement = false): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE job_codes
             SET job_code      = :job_code,
                 description   = :description,
                 active        = :active,
                 is_management = :is_management
             WHERE job_code_id = :job_code_id"
        );
        $stmt->bindValue(':job_code_id',   $jobCodeId,    PDO::PARAM_INT);
        $stmt->bindValue(':job_code',      $jobCode,      PDO::PARAM_STR);
        $stmt->bindValue(':description',   $description,  PDO::PARAM_STR);
        $stmt->bindValue(':active',        $active,       PDO::PARAM_BOOL);
        $stmt->bindValue(':is_management', $isManagement, PDO::PARAM_BOOL);
        $stmt->execute();
    }

    public function delete(int $jobCodeId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM job_codes WHERE job_code_id = :job_code_id");
        $stmt->execute([':job_code_id' => $jobCodeId]);
    }

    public function listByDepartment(int $departmentId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT jc.job_code_id, jc.job_code, COALESCE(jc.description,'') AS description
             FROM job_codes jc
             JOIN department_job_codes djc ON djc.job_code_id = jc.job_code_id
             WHERE djc.department_id = :department_id AND jc.active = TRUE
             ORDER BY jc.job_code"
        );
        $stmt->execute([':department_id' => $departmentId]);
        return $stmt->fetchAll();
    }

    /**
     * Returns all active job codes grouped by department_id.
     * Departments with no assignments will not appear as keys.
     * Format: [dept_id => [['job_code_id'=>…,'job_code'=>…,'description'=>…], …], …]
     */
    public function getAllGroupedByDepartment(): array
    {
        $stmt = $this->pdo->query(
            "SELECT djc.department_id, jc.job_code_id, jc.job_code,
                    COALESCE(jc.description,'') AS description
             FROM job_codes jc
             JOIN department_job_codes djc ON djc.job_code_id = jc.job_code_id
             WHERE jc.active = TRUE
             ORDER BY djc.department_id, jc.job_code"
        );
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $deptId = (int)$row['department_id'];
            $result[$deptId][] = [
                'job_code_id' => (int)$row['job_code_id'],
                'job_code'    => $row['job_code'],
                'description' => $row['description'],
            ];
        }
        return $result;
    }

    public function getSystemsForJobCode(int $jobCodeId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.system_id, s.system_name, s.description
             FROM systems s
             JOIN job_code_system jcs ON s.system_id = jcs.system_id
             WHERE jcs.job_code_id = :job_code_id AND s.active = TRUE
             ORDER BY s.system_name"
        );
        $stmt->execute([':job_code_id' => $jobCodeId]);
        return $stmt->fetchAll();
    }

    public function getExpectedSystemsForJobCode(int $jobCodeId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.system_id, s.system_name 
             FROM job_code_system jcs 
             JOIN systems s ON s.system_id = jcs.system_id 
             WHERE jcs.job_code_id = ? 
             ORDER BY s.system_name"
        );
        $stmt->execute([$jobCodeId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAllJobCodeSystemMappings(): array
    {
        $stmt = $this->pdo->query(
            "SELECT jc.job_code_id, jc.job_code, jc.description AS job_description,
                    s.system_id, s.system_name, s.description AS system_description
             FROM job_codes jc
             JOIN job_code_system jcs ON jc.job_code_id = jcs.job_code_id
             JOIN systems s ON jcs.system_id = s.system_id
             WHERE jc.active = TRUE AND s.active = TRUE
             ORDER BY jc.job_code, s.system_name"
        );
        return $stmt->fetchAll();
    }

    public function setSystemsForJobCode(int $jobCodeId, array $systemIds): void
    {
        error_log("setSystemsForJobCode called for job {$jobCodeId} with " . count($systemIds) . " systems: " . implode(',', $systemIds));

        // Remove existing mappings
        $stmt = $this->pdo->prepare("DELETE FROM job_code_system WHERE job_code_id = :job_code_id");
        $stmt->execute([':job_code_id' => $jobCodeId]);
        error_log("Deleted old mappings for job {$jobCodeId}");

        // Add new mappings
        if (!empty($systemIds)) {
            $placeholders = [];
            $params = [':job_code_id' => $jobCodeId];
            foreach ($systemIds as $i => $systemId) {
                $placeholders[] = "(:job_code_id, :system_id_$i)";
                $params[":system_id_$i"] = (int)$systemId;
            }
            $sql = "INSERT INTO job_code_system (job_code_id, system_id) VALUES " . implode(', ', $placeholders);
            error_log("Executing: " . $sql);

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            error_log("Inserted new mappings for job {$jobCodeId}");
        }
    }
}
