<?php

declare(strict_types=1);

namespace App\Connectors\Normalization;

final class IdentityResolution
{
    public const STRATEGY_NONE = 'none';
    public const STRATEGY_EMPLOYEE_ID_HASH = 'employee_id_hash';
    public const STRATEGY_EMAIL_HASH = 'email_hash';
    public const STRATEGY_FUZZY_NAME_DOB = 'fuzzy_name_dob';

    public function __construct(
        public readonly ?string $identityId,
        public readonly string $matchStrategy,
        public readonly float $confidence,
    ) {
    }

    public function isResolved(): bool
    {
        return $this->identityId !== null;
    }
}
