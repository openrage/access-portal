<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class EmailEventRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    // =========================================================
    // Events
    // =========================================================

    public function listAll(): array
    {
        return $this->pdo->query(
            "SELECT * FROM email_events ORDER BY source, event_key"
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function find(string $key): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM email_events WHERE event_key = :k");
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Insert event metadata if missing. Never overwrites admin edits.
     */
    public function insertEventIfMissing(array $event): bool
    {
        $sql = "INSERT INTO email_events
                    (event_key, label, description, source, available_placeholders, enabled)
                VALUES (:k, :label, :desc, :src, :ph, :en)
                ON CONFLICT (event_key) DO NOTHING";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':k'    => $event['key'],
            ':label'=> $event['label'],
            ':desc' => $event['description'] ?? '',
            ':src'  => $event['source'] ?? 'core',
            ':ph'   => json_encode(array_values($event['available_placeholders'] ?? [])),
            ':en'   => isset($event['enabled']) ? (bool) $event['enabled'] : true,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function setEventEnabled(string $key, bool $enabled): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE email_events SET enabled = :en, updated_at = now() WHERE event_key = :k"
        );
        $stmt->execute([':en' => $enabled, ':k' => $key]);
    }

    // =========================================================
    // Template Groups
    // =========================================================

    public function listGroups(string $key): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM email_template_groups WHERE event_key = :k ORDER BY group_id"
        );
        $stmt->execute([':k' => $key]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function listEnabledGroups(string $key): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM email_template_groups
              WHERE event_key = :k AND enabled = TRUE
              ORDER BY group_id"
        );
        $stmt->execute([':k' => $key]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function findGroup(int $groupId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM email_template_groups WHERE group_id = :id");
        $stmt->execute([':id' => $groupId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function countGroups(string $key): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM email_template_groups WHERE event_key = :k"
        );
        $stmt->execute([':k' => $key]);
        return (int) $stmt->fetchColumn();
    }

    public function addGroup(string $key, string $name, string $subject, string $body, bool $enabled = true): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO email_template_groups (event_key, name, subject_template, body_template, enabled)
                  VALUES (:k, :name, :subj, :body, :en)
              RETURNING group_id"
        );
        $stmt->execute([
            ':k' => $key, ':name' => $name, ':subj' => $subject, ':body' => $body, ':en' => $enabled,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function updateGroup(int $groupId, string $name, string $subject, string $body, bool $enabled): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE email_template_groups
                SET name = :name, subject_template = :subj, body_template = :body,
                    enabled = :en, updated_at = now()
              WHERE group_id = :id"
        );
        $stmt->execute([
            ':name' => $name, ':subj' => $subject, ':body' => $body,
            ':en'   => $enabled, ':id'  => $groupId,
        ]);
    }

    public function setGroupEnabled(int $groupId, bool $enabled): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE email_template_groups SET enabled = :en, updated_at = now() WHERE group_id = :id"
        );
        $stmt->execute([':en' => $enabled, ':id' => $groupId]);
    }

    public function deleteGroup(int $groupId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM email_template_groups WHERE group_id = :id");
        $stmt->execute([':id' => $groupId]);
    }

    // =========================================================
    // Recipients (hang off a template group)
    // =========================================================

    public function listRecipients(int $groupId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM email_event_recipients
              WHERE group_id = :g
              ORDER BY recipient_type, email"
        );
        $stmt->execute([':g' => $groupId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function listEnabledRecipients(int $groupId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM email_event_recipients
              WHERE group_id = :g AND enabled = TRUE
              ORDER BY recipient_type, email"
        );
        $stmt->execute([':g' => $groupId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function countRecipients(int $groupId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM email_event_recipients WHERE group_id = :g"
        );
        $stmt->execute([':g' => $groupId]);
        return (int) $stmt->fetchColumn();
    }

    public function findRecipient(int $recipientId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM email_event_recipients WHERE recipient_id = :id"
        );
        $stmt->execute([':id' => $recipientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function addRecipient(int $groupId, string $email, string $label, string $type): int
    {
        $type = in_array($type, ['to', 'cc', 'bcc'], true) ? $type : 'to';
        $stmt = $this->pdo->prepare(
            "INSERT INTO email_event_recipients (group_id, email, label, recipient_type)
                  VALUES (:g, :email, :label, :type)
              RETURNING recipient_id"
        );
        $stmt->execute([
            ':g' => $groupId, ':email' => $email, ':label' => $label, ':type' => $type,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function deleteRecipient(int $recipientId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM email_event_recipients WHERE recipient_id = :id");
        $stmt->execute([':id' => $recipientId]);
    }

    public function setRecipientEnabled(int $recipientId, bool $enabled): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE email_event_recipients SET enabled = :en WHERE recipient_id = :id"
        );
        $stmt->execute([':en' => $enabled, ':id' => $recipientId]);
    }
}
