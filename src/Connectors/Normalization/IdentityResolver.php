<?php

declare(strict_types=1);

namespace App\Connectors\Normalization;

use App\Repositories\IdentityMatchRulesRepository;
use App\Repositories\IdentityRepository;
use App\Tenancy\TenantContext;

final class IdentityResolver
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly IdentityRepository $identities,
        private readonly IdentityMatchRulesRepository $rules,
    ) {
    }

    public function resolve(SdcRecord $record): IdentityResolution
    {
        $rules = $this->rules->getRulesForTenant();
        $priority = $rules['priority'] ?? [
            IdentityResolution::STRATEGY_EMPLOYEE_ID_HASH,
            IdentityResolution::STRATEGY_EMAIL_HASH,
            IdentityResolution::STRATEGY_FUZZY_NAME_DOB,
        ];

        foreach ($priority as $strategy) {
            $resolution = match ($strategy) {
                IdentityResolution::STRATEGY_EMPLOYEE_ID_HASH => $this->byEmployeeIdHash($record),
                IdentityResolution::STRATEGY_EMAIL_HASH => $this->byEmailHash($record),
                IdentityResolution::STRATEGY_FUZZY_NAME_DOB => $this->byFuzzyNameDob($record, $rules),
                default => null,
            };

            if ($resolution !== null && $resolution->isResolved()) {
                return $resolution;
            }
        }

        return new IdentityResolution(
            identityId: null,
            matchStrategy: IdentityResolution::STRATEGY_NONE,
            confidence: 0.0,
        );
    }

    private function byEmployeeIdHash(SdcRecord $record): ?IdentityResolution
    {
        $hash = $record->identityHint['employee_id_hash'] ?? null;
        if ($hash === null) {
            return null;
        }

        $row = $this->identities->findByEmployeeIdHash($hash);
        if ($row === null) {
            return null;
        }

        return new IdentityResolution(
            identityId: (string) $row['id'],
            matchStrategy: IdentityResolution::STRATEGY_EMPLOYEE_ID_HASH,
            confidence: 1.0,
        );
    }

    private function byEmailHash(SdcRecord $record): ?IdentityResolution
    {
        $hash = $record->identityHint['email_hash'] ?? null;
        if ($hash === null) {
            return null;
        }

        $row = $this->identities->findByEmailHash($hash);
        if ($row === null) {
            return null;
        }

        return new IdentityResolution(
            identityId: (string) $row['id'],
            matchStrategy: IdentityResolution::STRATEGY_EMAIL_HASH,
            confidence: 0.95,
        );
    }

    /**
     * @param array<string, mixed> $rules
     */
    private function byFuzzyNameDob(SdcRecord $record, array $rules): ?IdentityResolution
    {
        $cfg = $rules['fuzzy_name_dob'] ?? [];
        if (!is_array($cfg) || empty($cfg['enabled'])) {
            return null;
        }

        $name = isset($record->attributes['display_name']) ? (string) $record->attributes['display_name'] : null;
        $dob = isset($record->attributes['dob']) ? (string) $record->attributes['dob'] : null;

        if ($name === null || $name === '' || $dob === null || $dob === '') {
            return null;
        }

        $threshold = isset($cfg['threshold']) ? (float) $cfg['threshold'] : 0.85;
        $row = $this->identities->fuzzyMatch($name, $dob, $threshold);
        if ($row === null) {
            return null;
        }

        $score = isset($row['score']) ? (float) $row['score'] : $threshold;

        return new IdentityResolution(
            identityId: (string) $row['id'],
            matchStrategy: IdentityResolution::STRATEGY_FUZZY_NAME_DOB,
            confidence: $score,
        );
    }
}
