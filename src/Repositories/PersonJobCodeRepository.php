<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PersonJobCodeRepository
{
    public function __construct(private PDO $pdo) {}

    public function listActiveJobCodeIds(int $personId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT job_code_id
             FROM person_job_codes
             WHERE person_id = :pid AND end_date IS NULL
             ORDER BY start_date"
        );
        $stmt->execute([":pid" => $personId]);
        return array_map("intval", array_column($stmt->fetchAll(), "job_code_id"));
    }

    /**
     * Set the active job codes to exactly $newJobCodeIds as of $effectiveDate.
     * Any active codes not in the new set are ended.
     * Any missing codes are inserted with start_date = effectiveDate.
     */
    public function setActiveJobCodes(int $personId, array $newJobCodeIds, string $effectiveDate): void
    {
        $newJobCodeIds = array_values(array_unique(array_map("intval", $newJobCodeIds)));

        // If no new codes provided, do nothing (caller should validate).
        if (count($newJobCodeIds) < 1) {
            return;
        }

        // End active codes not in new set
        $end = $this->pdo->prepare(
            "UPDATE person_job_codes
             SET end_date = :eff
             WHERE person_id = :pid
               AND end_date IS NULL
               AND job_code_id <> ALL(:keep)"
        );

        $keep = "{" . implode(",", $newJobCodeIds) . "}";
        $end->execute([":eff" => $effectiveDate, ":pid" => $personId, ":keep" => $keep]);

        // Insert missing codes (start_date = effectiveDate)
        $ins = $this->pdo->prepare(
            "INSERT INTO person_job_codes (person_id, job_code_id, start_date)
             VALUES (:pid, :jid, :eff)
             ON CONFLICT DO NOTHING"
        );

        foreach ($newJobCodeIds as $jid) {
            $ins->execute([":pid" => $personId, ":jid" => (int)$jid, ":eff" => $effectiveDate]);
        }
    }

    public function endAll(int $personId, string $effectiveDate): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE person_job_codes
             SET end_date = :eff
             WHERE person_id = :pid AND end_date IS NULL"
        );
        $stmt->execute([":eff" => $effectiveDate, ":pid" => $personId]);
    }
}
