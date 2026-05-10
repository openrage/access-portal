<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PortalUserRepository
{
    public function __construct(private PDO $pdo) {}

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM portal_users WHERE username = :username LIMIT 1"
        );
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        return $this->decode($row);
    }

    public function findById(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM portal_users WHERE user_id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        return $this->decode($row);
    }

    public function listAll(): array
    {
        $rows = $this->pdo->query(
            "SELECT * FROM portal_users ORDER BY username ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'decode'], $rows);
    }

    /**
     * Called on every successful login — updates display name, AD-derived roles,
     * and last-seen timestamp without overwriting manual_roles or status.
     */
    public function upsertOnLogin(string $username, string $displayName, string $adSyncedAt, array $adRoles = []): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO portal_users (username, display_name, ad_roles, ad_synced_at)
            VALUES (:username, :display_name, :ad_roles, :ad_synced_at)
            ON CONFLICT (username) DO UPDATE SET
                display_name = EXCLUDED.display_name,
                ad_roles     = EXCLUDED.ad_roles,
                ad_synced_at = EXCLUDED.ad_synced_at,
                updated_at   = now()
        ");
        $stmt->execute([
            ':username'     => $username,
            ':display_name' => $displayName,
            ':ad_roles'     => json_encode(array_values($adRoles)),
            ':ad_synced_at' => $adSyncedAt,
        ]);
    }

    private function decode(array $row): array
    {
        $row['ad_roles']     = json_decode($row['ad_roles']     ?? '[]', true) ?: [];
        $row['manual_roles'] = json_decode($row['manual_roles'] ?? '[]', true) ?: [];
        return $row;
    }

    public function create(
        string  $username,
        string  $displayName,
        string  $status,
        array   $manualRoles,
        ?string $notes
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO portal_users (username, display_name, status, manual_roles, notes)
            VALUES (:username, :display_name, :status, :manual_roles, :notes)
            RETURNING user_id
        ");
        $stmt->execute([
            ':username'     => $username,
            ':display_name' => $displayName,
            ':status'       => $status,
            ':manual_roles' => json_encode(array_values($manualRoles)),
            ':notes'        => $notes,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function update(
        int     $userId,
        string  $displayName,
        string  $status,
        array   $manualRoles,
        ?string $notes
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE portal_users SET
                display_name = :display_name,
                status       = :status,
                manual_roles = :manual_roles,
                notes        = :notes,
                updated_at   = now()
            WHERE user_id = :user_id
        ");
        $stmt->execute([
            ':user_id'      => $userId,
            ':display_name' => $displayName,
            ':status'       => $status,
            ':manual_roles' => json_encode(array_values($manualRoles)),
            ':notes'        => $notes,
        ]);
    }

    public function delete(int $userId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM portal_users WHERE user_id = :id");
        $stmt->execute([':id' => $userId]);
    }
}
