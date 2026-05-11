<?php

declare(strict_types=1);

namespace App\Connectors\Normalization;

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
     * @param array<string, mixed> $row Wire-format row from a DecryptedPayload.
     */
    public static function fromArray(array $row): self
    {
        $hint = $row['identity_hint'] ?? [];
        if (!is_array($hint)) {
            $hint = [];
        }

        $groups = $row['group_memberships'] ?? [];
        if (!is_array($groups)) {
            $groups = [];
        }

        $attrs = $row['attributes'] ?? [];
        if (is_object($attrs)) {
            $attrs = (array) $attrs;
        }
        if (!is_array($attrs)) {
            $attrs = [];
        }

        return new self(
            externalId: (string) ($row['external_id'] ?? ''),
            identityHint: array_filter([
                'email_hash' => isset($hint['email_hash']) ? (string) $hint['email_hash'] : null,
                'employee_id_hash' => isset($hint['employee_id_hash']) ? (string) $hint['employee_id_hash'] : null,
                'username' => isset($hint['username']) ? (string) $hint['username'] : null,
            ], static fn ($v): bool => $v !== null && $v !== ''),
            accountStatus: (string) ($row['account_status'] ?? 'unknown'),
            groupMemberships: array_values(array_map('strval', $groups)),
            lastActivityAt: isset($row['last_activity_at']) ? (string) $row['last_activity_at'] : null,
            attributes: $attrs,
        );
    }
}
