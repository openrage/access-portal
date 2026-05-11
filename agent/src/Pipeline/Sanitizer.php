<?php

declare(strict_types=1);

namespace Agent\Pipeline;

use Agent\Sources\RawRecord;
use Agent\Sources\SourceConfig;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;

final class Sanitizer
{
    /**
     * Hard denylist enforced regardless of per-source allowlist. Mirrors the
     * Phase 1 contract field-stripping rules. Matches by lower-cased key,
     * substring-aware for the password/SD families.
     *
     * @var list<string>
     */
    private const DENYLIST_EXACT = [
        'userpassword',
        'unicodepwd',
        'ntsecuritydescriptor',
        'kerberos_ticket',
        'tgt',
        'session_token',
        'oauth_token',
        'refresh_token',
        'api_key',
        'mfa_seed',
        'totp_secret',
        'biometric_template',
        'biometric_sample',
    ];

    /**
     * @var list<string>
     */
    private const DENYLIST_SUBSTRINGS = [
        'password',
        'passwd',
        'pwd_hash',
        'nthash',
        'lmhash',
        'kerberos',
        'session',
        'biometric',
        'securitydescriptor',
        'security_descriptor',
    ];

    private const VALID_STATUS = ['active', 'disabled', 'locked', 'deleted', 'unknown'];

    public function __construct(
        private readonly string $agentLocalSalt,
        private readonly LoggerInterface $logger,
    ) {
        if (strlen($this->agentLocalSalt) < 32) {
            throw new \InvalidArgumentException('Agent-local salt must be at least 32 bytes.');
        }
    }

    public function sanitize(RawRecord $raw, SourceConfig $config): SdcRecord
    {
        $denylisted = $this->stripDenylist($raw->nativeAttributes);
        $allowlisted = $this->applyAllowlist($denylisted, $config->fieldAllowlist);

        $identityHint = $this->buildIdentityHint($denylisted);
        $accountStatus = $this->normalizeStatus($denylisted['account_status'] ?? null);
        $groupMemberships = $this->extractGroups($denylisted);
        $lastActivityAt = $this->normalizeTimestamp($denylisted['last_activity_at'] ?? $denylisted['lastlogontimestamp'] ?? null);

        $attributes = $this->coerceScalars($allowlisted);

        $record = new SdcRecord(
            externalId: $raw->externalId,
            identityHint: $identityHint,
            accountStatus: $accountStatus,
            groupMemberships: $groupMemberships,
            lastActivityAt: $lastActivityAt,
            attributes: $attributes,
        );

        $this->assertNoDenylistInOutput($record);

        return $record;
    }

    /**
     * @param array<string, mixed> $native
     * @return array<string, mixed>
     */
    private function stripDenylist(array $native): array
    {
        $clean = [];

        foreach ($native as $key => $value) {
            if ($this->isDenylisted((string) $key)) {
                $this->logger->warning('sanitizer.denylist.dropped', ['key' => (string) $key]);
                continue;
            }

            $clean[(string) $key] = $value;
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $clean
     * @param list<string>         $allowlist
     * @return array<string, mixed>
     */
    private function applyAllowlist(array $clean, array $allowlist): array
    {
        $allowed = array_flip(array_map('strtolower', $allowlist));
        $out = [];

        foreach ($clean as $key => $value) {
            if (isset($allowed[strtolower((string) $key)])) {
                $out[(string) $key] = $value;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $clean
     * @return array{email_hash?: string, employee_id_hash?: string, username?: string}
     */
    private function buildIdentityHint(array $clean): array
    {
        $hint = [];

        $email = $clean['mail'] ?? $clean['email'] ?? $clean['userprincipalname'] ?? null;
        if (is_string($email) && $email !== '') {
            $hint['email_hash'] = $this->hash(strtolower(trim($email)));
        }

        $employeeId = $clean['employeeid'] ?? $clean['employee_id'] ?? null;
        if (is_string($employeeId) && $employeeId !== '') {
            $hint['employee_id_hash'] = $this->hash(trim($employeeId));
        }

        $username = $clean['samaccountname'] ?? $clean['username'] ?? null;
        if (is_string($username) && $username !== '') {
            $hint['username'] = strtolower($username);
        }

        return $hint;
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, $this->agentLocalSalt);
    }

    private function normalizeStatus(mixed $status): string
    {
        if (is_string($status)) {
            $lower = strtolower(trim($status));
            if (in_array($lower, self::VALID_STATUS, true)) {
                return $lower;
            }
        }

        return 'unknown';
    }

    /**
     * @param array<string, mixed> $clean
     * @return list<string>
     */
    private function extractGroups(array $clean): array
    {
        $raw = $clean['memberof'] ?? $clean['groups'] ?? $clean['group_memberships'] ?? [];
        if (is_string($raw)) {
            $raw = [$raw];
        }
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $g) {
            if (!is_string($g)) {
                continue;
            }

            if (preg_match('/^CN=([^,]+),/i', $g, $m) === 1) {
                $out[] = $m[1];
            } else {
                $out[] = $g;
            }
        }

        return array_values(array_unique($out));
    }

    private function normalizeTimestamp(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === '0') {
            return null;
        }

        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $intVal = (int) $value;

            if ($intVal > 100000000000) {
                $unix = (int) (($intVal - 116444736000000000) / 10000000);
                if ($unix <= 0) {
                    return null;
                }
                return (new DateTimeImmutable('@' . $unix))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            }

            return (new DateTimeImmutable('@' . $intVal))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }

        if (is_string($value)) {
            try {
                $dt = new DateTimeImmutable($value);
                return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $allowlisted
     * @return array<string, string|int|float|bool|null>
     */
    private function coerceScalars(array $allowlisted): array
    {
        $reservedKeys = ['mail', 'email', 'userprincipalname', 'employeeid', 'employee_id',
            'samaccountname', 'username', 'memberof', 'groups', 'group_memberships',
            'account_status', 'last_activity_at', 'lastlogontimestamp'];

        $out = [];

        foreach ($allowlisted as $k => $v) {
            if (in_array(strtolower((string) $k), $reservedKeys, true)) {
                continue;
            }

            if (is_array($v) || is_object($v)) {
                $this->logger->warning('sanitizer.attribute.non_scalar.dropped', ['key' => (string) $k]);
                continue;
            }

            $out[(string) $k] = $v;
        }

        return $out;
    }

    private function isDenylisted(string $key): bool
    {
        $lower = strtolower($key);

        if (in_array($lower, self::DENYLIST_EXACT, true)) {
            return true;
        }

        foreach (self::DENYLIST_SUBSTRINGS as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function assertNoDenylistInOutput(SdcRecord $record): void
    {
        foreach (array_keys($record->attributes) as $k) {
            if ($this->isDenylisted((string) $k)) {
                throw new SanitizerViolationException(
                    violatingKey: (string) $k,
                    reason: 'Denylisted attribute survived sanitization.',
                );
            }
        }
    }
}
