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
     *
     * Steps:
     *   1. End active codes not in the new set (existing transfer "remove" leg).
     *   2. Dedup: if a kept code already has multiple active rows (a stale
     *      "Bartender, Bartender" left over from a prior transfer that
     *      double-inserted), keep the earliest start_date and end-date the
     *      rest as of effectiveDate.
     *   3. Insert any code in the new set that is NOT already active.
     *
     * Why the NOT EXISTS guard on insert: the table's PK is
     *   (person_id, job_code_id, start_date)
     * so an INSERT with a NEW start_date for a code the person is already
     * actively holding does not collide on the PK and previously created
     * a duplicate active row on every transfer. The guard skips that
     * insert entirely.
     *
     * Behaviorally this is a bug fix only — flows where the person had no
     * pre-existing active row for a code (new hire, rehire after
     * termination) still get fresh inserts; their NOT EXISTS check passes.
     */
    public function setActiveJobCodes(int $personId, array $newJobCodeIds, string $effectiveDate): void
    {
        $newJobCodeIds = array_values(array_unique(array_map("intval", $newJobCodeIds)));

        // If no new codes provided, do nothing (caller should validate).
        if (count($newJobCodeIds) < 1) {
            return;
        }

        $keep = "{" . implode(",", $newJobCodeIds) . "}";

        // 1. End active codes not in the new set.
        $end = $this->pdo->prepare(
            "UPDATE person_job_codes
             SET end_date = :eff
             WHERE person_id = :pid
               AND end_date IS NULL
               AND job_code_id <> ALL(:keep)"
        );
        $end->execute([":eff" => $effectiveDate, ":pid" => $personId, ":keep" => $keep]);

        // 2. Heal pre-existing duplicates: keep the earliest active start_date
        //    per (person, job_code), end the rest. No-op when no duplicates
        //    exist, so non-transfer flows are unaffected.
        $dedup = $this->pdo->prepare(
            "UPDATE person_job_codes pjc
                SET end_date = :eff
              WHERE pjc.person_id   = :pid
                AND pjc.end_date    IS NULL
                AND pjc.job_code_id = ANY(:keep)
                AND EXISTS (
                    SELECT 1 FROM person_job_codes older
                     WHERE older.person_id   = pjc.person_id
                       AND older.job_code_id = pjc.job_code_id
                       AND older.end_date    IS NULL
                       AND older.start_date  < pjc.start_date
                )"
        );
        $dedup->execute([":eff" => $effectiveDate, ":pid" => $personId, ":keep" => $keep]);

        // 3. Insert codes that are NOT already active. Distinct named
        //    placeholders are required because PDO_pgsql uses native
        //    prepares — a name appearing twice in the SQL would trip
        //    HY093 with a single value.
        $ins = $this->pdo->prepare(
            "INSERT INTO person_job_codes (person_id, job_code_id, start_date)
             SELECT :pid_a, :jid_a, :eff
              WHERE NOT EXISTS (
                  SELECT 1 FROM person_job_codes
                   WHERE person_id   = :pid_b
                     AND job_code_id = :jid_b
                     AND end_date    IS NULL
              )
             ON CONFLICT DO NOTHING"
        );

        foreach ($newJobCodeIds as $jid) {
            $ins->execute([
                ":pid_a" => $personId,
                ":jid_a" => (int)$jid,
                ":eff"   => $effectiveDate,
                ":pid_b" => $personId,
                ":jid_b" => (int)$jid,
            ]);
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
