<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class PeopleCustomFieldRepository
{
    public function __construct(private PDO $pdo) {}

    // ========================
    // Field Definitions
    // ========================

    public function listAll(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM people_custom_fields ORDER BY sort_order, field_label"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listActive(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM people_custom_fields WHERE active = TRUE ORDER BY sort_order, field_label"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listActiveVisibleInList(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM people_custom_fields WHERE active = TRUE AND show_in_list = TRUE ORDER BY sort_order, field_label"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Active custom fields whose `show_on_<form>` flag is true. Powers the
     * per-form visibility toggle on the admin custom fields UI.
     *
     * Allowed $form values: new_hire, transfer, termination, rehire.
     * Anything else returns an empty array.
     */
    public function listForForm(string $form): array
    {
        // Whitelist the column to keep the dynamic SQL safe.
        $col = match ($form) {
            'new_hire'    => 'show_on_new_hire',
            'transfer'    => 'show_on_transfer',
            'termination' => 'show_on_termination',
            'rehire'      => 'show_on_rehire',
            default       => null,
        };
        if ($col === null) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            "SELECT * FROM people_custom_fields
              WHERE active = TRUE AND {$col} = TRUE
              ORDER BY sort_order, field_label"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM people_custom_fields WHERE field_id = :id");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * $showOn keys: new_hire, transfer, termination, rehire. Any missing
     * key defaults to true (show everywhere) so existing callers that
     * don't pass it preserve the old behavior.
     */
    public function create(
        string $fieldLabel,
        string $fieldName,
        string $fieldType,
        ?string $fieldOptions,
        bool $isRequired,
        bool $showInList,
        int $sortOrder,
        array $showOn = []
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO people_custom_fields
                (field_label, field_name, field_type, field_options,
                 is_required, show_in_list, sort_order, active,
                 show_on_new_hire, show_on_transfer,
                 show_on_termination, show_on_rehire)
            VALUES
                (:label, :name, :type, :options,
                 :required, :show, :order, TRUE,
                 :on_new_hire, :on_transfer, :on_termination, :on_rehire)
            RETURNING field_id
        ");
        $stmt->execute([
            ':label'          => $fieldLabel,
            ':name'           => $fieldName,
            ':type'           => $fieldType,
            ':options'        => $fieldOptions,
            ':required'       => $isRequired  ? 'true' : 'false',
            ':show'           => $showInList  ? 'true' : 'false',
            ':order'          => $sortOrder,
            ':on_new_hire'    => ($showOn['new_hire']    ?? true) ? 'true' : 'false',
            ':on_transfer'    => ($showOn['transfer']    ?? true) ? 'true' : 'false',
            ':on_termination' => ($showOn['termination'] ?? true) ? 'true' : 'false',
            ':on_rehire'      => ($showOn['rehire']      ?? true) ? 'true' : 'false',
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function update(
        int $id,
        string $fieldLabel,
        string $fieldName,
        string $fieldType,
        ?string $fieldOptions,
        bool $isRequired,
        bool $showInList,
        int $sortOrder,
        bool $active,
        array $showOn = []
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE people_custom_fields SET
                field_label         = :label,
                field_name          = :name,
                field_type          = :type,
                field_options       = :options,
                is_required         = :required,
                show_in_list        = :show,
                sort_order          = :order,
                active              = :active,
                show_on_new_hire    = :on_new_hire,
                show_on_transfer    = :on_transfer,
                show_on_termination = :on_termination,
                show_on_rehire      = :on_rehire,
                updated_at          = now()
            WHERE field_id = :id
        ");
        $stmt->execute([
            ':label'          => $fieldLabel,
            ':name'           => $fieldName,
            ':type'           => $fieldType,
            ':options'        => $fieldOptions,
            ':required'       => $isRequired ? 'true' : 'false',
            ':show'           => $showInList  ? 'true' : 'false',
            ':order'          => $sortOrder,
            ':active'         => $active      ? 'true' : 'false',
            ':on_new_hire'    => ($showOn['new_hire']    ?? true) ? 'true' : 'false',
            ':on_transfer'    => ($showOn['transfer']    ?? true) ? 'true' : 'false',
            ':on_termination' => ($showOn['termination'] ?? true) ? 'true' : 'false',
            ':on_rehire'      => ($showOn['rehire']      ?? true) ? 'true' : 'false',
            ':id'             => $id,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM people_custom_fields WHERE field_id = :id");
        $stmt->execute([':id' => $id]);
    }

    public function fieldNameExists(string $fieldName, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                "SELECT 1 FROM people_custom_fields WHERE field_name = :name AND field_id <> :id"
            );
            $stmt->execute([':name' => $fieldName, ':id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT 1 FROM people_custom_fields WHERE field_name = :name"
            );
            $stmt->execute([':name' => $fieldName]);
        }
        return (bool)$stmt->fetchColumn();
    }

    // ========================
    // Field Values
    // ========================

    /**
     * Returns [field_id => field_value] for a person.
     */
    public function getValuesForPerson(int $personId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT field_id, field_value FROM people_custom_field_values WHERE person_id = :pid"
        );
        $stmt->execute([':pid' => $personId]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['field_id']] = $row['field_value'];
        }
        return $map;
    }

    /**
     * Returns all active fields with their current value for a person.
     * Each row: field_id, field_label, field_name, field_type, field_options,
     *           is_required, sort_order, field_value (may be null).
     */
    public function getActiveFieldsWithValuesForPerson(int $personId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                f.field_id,
                f.field_label,
                f.field_name,
                f.field_type,
                f.field_options,
                f.is_required,
                f.sort_order,
                v.field_value
            FROM people_custom_fields f
            LEFT JOIN people_custom_field_values v
                   ON v.field_id = f.field_id AND v.person_id = :pid
            WHERE f.active = TRUE
            ORDER BY f.sort_order, f.field_label
        ");
        $stmt->execute([':pid' => $personId]);
        return $stmt->fetchAll();
    }

    public function setValueForPerson(int $personId, int $fieldId, ?string $value): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO people_custom_field_values (person_id, field_id, field_value, updated_at)
            VALUES (:pid, :fid, :val, now())
            ON CONFLICT (person_id, field_id)
            DO UPDATE SET field_value = EXCLUDED.field_value, updated_at = now()
        ");
        $stmt->execute([':pid' => $personId, ':fid' => $fieldId, ':val' => $value]);
    }

    /**
     * Batch-upsert custom values for a person.
     * $values is [field_id => value_string].
     */
    public function setAllValuesForPerson(int $personId, array $values): void
    {
        foreach ($values as $fieldId => $value) {
            $this->setValueForPerson($personId, (int)$fieldId, ($value === '' || $value === null) ? null : $value);
        }
    }

    /**
     * Get person_ids whose custom field values match a search term.
     */
    public function searchPersonIdsByCustomFields(string $term): array
    {
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT person_id
            FROM people_custom_field_values
            WHERE field_value ILIKE :term
        ");
        $stmt->execute([':term' => '%' . $term . '%']);
        return array_column($stmt->fetchAll(), 'person_id');
    }

    /**
     * Returns custom field values keyed by person_id for a list of person_ids.
     * Returns [person_id => [field_id => value]].
     */
    public function getValuesForPersonIds(array $personIds): array
    {
        if (empty($personIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($personIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT person_id, field_id, field_value
            FROM people_custom_field_values
            WHERE person_id IN ($placeholders)
        ");
        $stmt->execute(array_values($personIds));
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['person_id']][(int)$row['field_id']] = $row['field_value'];
        }
        return $map;
    }
}
