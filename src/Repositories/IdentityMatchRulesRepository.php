<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Tenancy\TenantScopedRepository;
use PDO;

final class IdentityMatchRulesRepository extends TenantScopedRepository
{
    /** @var array<string, mixed> */
    private const DEFAULT_RULES = [
        'priority' => ['employee_id_hash', 'email_hash', 'fuzzy_name_dob'],
        'fuzzy_name_dob' => [
            'enabled' => false,
            'threshold' => 0.85,
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    public function getRulesForTenant(): array
    {
        $stmt = $this->scopedQuery(
            'SELECT identity_match_rules FROM tenant_settings '
            . 'WHERE tenant_id = :tenant_id LIMIT 1',
            [],
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || empty($row['identity_match_rules'])) {
            return self::DEFAULT_RULES;
        }

        $decoded = json_decode((string) $row['identity_match_rules'], true);
        if (!is_array($decoded)) {
            return self::DEFAULT_RULES;
        }

        return $decoded + self::DEFAULT_RULES;
    }

    /**
     * @param array<string, mixed> $rules
     */
    public function updateRules(array $rules): void
    {
        $json = json_encode($rules, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $stmt = $this->scopedQuery(
            'UPDATE tenant_settings SET identity_match_rules = :rules::jsonb, updated_at = now() '
            . 'WHERE tenant_id = :tenant_id',
            ['rules' => $json],
        );

        if ($stmt->rowCount() === 0) {
            $this->scopedInsert('tenant_settings', [
                'tenant_id' => $this->tenantContext->tenantId,
                'identity_match_rules' => $json,
            ]);
        }
    }
}
