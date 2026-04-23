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
            "SELECT job_code_id, job_code, COALESCE(description,'') AS description
             FROM job_codes
             WHERE active = TRUE
             ORDER BY job_code"
        );
        return $stmt->fetchAll();
    }
}
