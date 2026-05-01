<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class EmailEventRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listAll(): array
    {
        $sql = "SELECT * FROM email_events ORDER BY source, event_key";
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function find(string $key): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM email_events WHERE event_key = :k");
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Insert defaults if event does not exist. Never overwrites admin edits.
     * Returns true if a new row was inserted, false if it already existed.
     */
    public function insertIfMissing(array $event): bool
    {
        $sql = "INSERT INTO email_events
                    (event_key, label, description, source, subject_template, body_template, available_placeholders, enabled)
                VALUES (:k, :label, :desc, :src, :subj, :body, :ph, :en)
                ON CONFLICT (event_key) DO NOTHING";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':k'    => $event['key'],
            ':label'=> $event['label'],
            ':desc' => $event['description'] ?? '',
            ':src'  => $event['source'] ?? 'core',
            ':subj' => $event['subject_template'],
            ':body' => $event['body_template'],
            ':ph'   => json_encode(array_values($event['available_placeholders'] ?? [])),
            ':en'   => isset($event['enabled']) ? (bool)$event['enabled'] : true,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function update(string $key, string $subject, string $body, bool $enabled): void
    {
        $sql = "UPDATE email_events
                   SET subject_template = :subj,
                       body_template    = :body,
                       enabled          = :en,
                       updated_at       = now()
                 WHERE event_key = :k";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':subj' => $subject,
            ':body' => $body,
            ':en'   => $enabled,
            ':k'    => $key,
        ]);
    }

    public function setEnabled(string $key, bool $enabled): void
    {
        $stmt = $this->pdo->prepare("UPDATE email_events SET enabled = :en, updated_at = now() WHERE event_key = :k");
        $stmt->execute([':en' => $enabled, ':k' => $key]);
    }

    public function listRecipients(string $key): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM email_event_recipients WHERE event_key = :k ORDER BY recipient_type, email"
        );
        $stmt->execute([':k' => $key]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function listEnabledRecipients(string $key): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM email_event_recipients
              WHERE event_key = :k AND enabled = TRUE
              ORDER BY recipient_type, email"
        );
        $stmt->execute([':k' => $key]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function countRecipients(string $key): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM email_event_recipients WHERE event_key = :k");
        $stmt->execute([':k' => $key]);
        return (int) $stmt->fetchColumn();
    }

    public function addRecipient(string $key, string $email, string $label, string $type): int
    {
        $type = in_array($type, ['to', 'cc', 'bcc'], true) ? $type : 'to';
        $stmt = $this->pdo->prepare(
            "INSERT INTO email_event_recipients (event_key, email, label, recipient_type)
                  VALUES (:k, :email, :label, :type)
              RETURNING recipient_id"
        );
        $stmt->execute([
            ':k'     => $key,
            ':email' => $email,
            ':label' => $label,
            ':type'  => $type,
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
