<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class HrRequestPositionRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @param array<int> $jobCodeIds
     */
    public function insertPositions(int $requestId, array $jobCodeIds, string $kind): void
    {
        $jobCodeIds = array_values(array_unique(array_map("intval", $jobCodeIds)));

        $ins = $this->pdo->prepare(
            "INSERT INTO hr_request_positions (request_id, job_code_id, kind, sort_order)
             VALUES (:rid, :jid, :kind, :ord)
             ON CONFLICT DO NOTHING"
        );

        $ord = 1;
        foreach ($jobCodeIds as $jid) {
            $ins->execute([
                ":rid" => $requestId,
                ":jid" => $jid,
                ":kind" => $kind,
                ":ord" => $ord++,
            ]);
        }
    }
}
