<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AdGroupMappingRepository
{
    public function __construct(private PDO $pdo) {}

    public function listAll(): array
    {
        return $this->pdo->query(
            "SELECT * FROM ad_group_role_mappings ORDER BY portal_role ASC, ad_group_name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listEnabled(): array
    {
        return $this->pdo->query(
            "SELECT * FROM ad_group_role_mappings WHERE enabled = true ORDER BY portal_role ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM ad_group_role_mappings WHERE mapping_id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(string $adGroupDn, string $adGroupName, string $portalRole, bool $enabled): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO ad_group_role_mappings (ad_group_dn, ad_group_name, portal_role, enabled)
            VALUES (:dn, :name, :role, :enabled)
            RETURNING mapping_id
        ");
        $stmt->execute([
            ':dn'      => $adGroupDn,
            ':name'    => $adGroupName,
            ':role'    => $portalRole,
            ':enabled' => $enabled ? 'true' : 'false',
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function update(int $id, string $adGroupDn, string $adGroupName, string $portalRole, bool $enabled): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE ad_group_role_mappings SET
                ad_group_dn   = :dn,
                ad_group_name = :name,
                portal_role   = :role,
                enabled       = :enabled,
                updated_at    = now()
            WHERE mapping_id = :id
        ");
        $stmt->execute([
            ':id'      => $id,
            ':dn'      => $adGroupDn,
            ':name'    => $adGroupName,
            ':role'    => $portalRole,
            ':enabled' => $enabled ? 'true' : 'false',
        ]);
    }

    public function toggleEnabled(int $id, bool $enabled): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE ad_group_role_mappings SET enabled = :enabled, updated_at = now()
            WHERE mapping_id = :id
        ");
        $stmt->execute([':enabled' => $enabled ? 'true' : 'false', ':id' => $id]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM ad_group_role_mappings WHERE mapping_id = :id");
        $stmt->execute([':id' => $id]);
    }

    public function getRecentSyncLogs(int $limit = 10): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM ad_sync_log ORDER BY created_at DESC LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['details'] = json_decode($row['details'] ?? '{}', true) ?: [];
        }
        return $rows;
    }

    public function logSync(
        string  $triggeredBy,
        string  $status,
        int     $created,
        int     $updated,
        int     $skipped,
        ?string $error,
        array   $details
    ): void {
        $stmt = $this->pdo->prepare("
            INSERT INTO ad_sync_log
                (triggered_by, status, users_created, users_updated, users_skipped, error_message, details)
            VALUES
                (:triggered_by, :status, :created, :updated, :skipped, :error, :details)
        ");
        $stmt->execute([
            ':triggered_by' => $triggeredBy,
            ':status'       => $status,
            ':created'      => $created,
            ':updated'      => $updated,
            ':skipped'      => $skipped,
            ':error'        => $error,
            ':details'      => json_encode($details),
        ]);
    }
}
