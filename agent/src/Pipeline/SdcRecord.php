<?php

declare(strict_types=1);

namespace Agent\Pipeline;

final class SdcRecord
{
    /**
     * @param array{email_hash?: string, employee_id_hash?: string, username?: string} $identityHint
     * @param list<string>                                                              $groupMemberships
     * @param array<string, string|int|float|bool|null>                                 $attributes
     */
    public function __construct(
        public readonly string $externalId,
        public readonly array $identityHint,
        public readonly string $accountStatus,
        public readonly array $groupMemberships,
        public readonly ?string $lastActivityAt,
        public readonly array $attributes,
    ) {
    }

    /**
     * Wire-format projection. Keys match Phase 1 record schema exactly.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'external_id'       => $this->externalId,
            'identity_hint'     => $this->identityHint,
            'account_status'    => $this->accountStatus,
            'group_memberships' => $this->groupMemberships,
            'last_activity_at'  => $this->lastActivityAt,
            'attributes'        => (object) $this->attributes,
        ];
    }
}
