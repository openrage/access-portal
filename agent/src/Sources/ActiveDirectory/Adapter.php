<?php

declare(strict_types=1);

namespace Agent\Sources\ActiveDirectory;

use Agent\Sources\HealthStatus;
use Agent\Sources\RawRecord;
use Agent\Sources\SourceAdapterInterface;
use Agent\Sources\SourceCapabilities;
use Agent\Sources\SourceConfig;
use Agent\Vault\CredentialResolverInterface;
use DateTimeImmutable;
use Generator;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class Adapter implements SourceAdapterInterface
{
    /**
     * Hard-coded denylist enforced at extraction time. These attributes are never
     * read from the directory regardless of what is configured in field_allowlist.
     * Mirrors the Phase 1 contract; layered with Sanitizer's denylist for defense in depth.
     *
     * @var list<string>
     */
    private const HARD_DENYLIST = [
        'userpassword',
        'unicodepwd',
        'ntsecuritydescriptor',
        'msds-replattributemetadata',
        'lmhash',
        'nthash',
        'supplementalcredentials',
    ];

    private const PAGE_SIZE = 1000;

    public function __construct(
        private readonly CredentialResolverInterface $credentialResolver,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function discover(): SourceCapabilities
    {
        return new SourceCapabilities(
            sourceType: 'active_directory',
            supportedAttributes: [
                'samaccountname',
                'userprincipalname',
                'mail',
                'employeeid',
                'displayname',
                'useraccountcontrol',
                'lastlogontimestamp',
                'memberof',
                'whencreated',
                'whenchanged',
            ],
            supportsIncremental: true,
            supportsPaging: true,
            metadata: ['paging' => 'simple-paged-results-control'],
        );
    }

    public function extract(SourceConfig $config): iterable
    {
        $params = $config->connectionParams;
        $host = (string) ($params['host'] ?? '');
        $port = (int) ($params['port'] ?? 636);
        $baseDn = (string) ($params['base_dn'] ?? '');
        $filter = (string) ($params['filter'] ?? '(objectClass=user)');
        $useTls = (bool) ($params['use_tls'] ?? true);

        if ($host === '' || $baseDn === '') {
            throw new RuntimeException('AD adapter requires host and base_dn in connection_params.');
        }

        $attributes = $this->resolveAttributes($config->fieldAllowlist);

        $credential = $this->credentialResolver->resolve($config->credentialRef);

        $conn = ldap_connect($host, $port);
        if ($conn === false) {
            throw new RuntimeException('ldap_connect failed for ' . $host);
        }

        ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($conn, LDAP_OPT_NETWORK_TIMEOUT, 30);

        if ($useTls && stripos($host, 'ldaps://') !== 0) {
            if (!ldap_start_tls($conn)) {
                throw new RuntimeException('ldap_start_tls failed: ' . ldap_error($conn));
            }
        }

        if (!@ldap_bind($conn, $credential->username, $credential->secret)) {
            throw new RuntimeException('AD bind failed: ' . ldap_error($conn));
        }

        try {
            yield from $this->pagedSearch($conn, $baseDn, $filter, $attributes);
        } finally {
            @ldap_unbind($conn);
        }
    }

    public function healthCheck(): HealthStatus
    {
        return new HealthStatus(
            state: HealthStatus::OK,
            message: 'AD adapter loaded; per-source bind health is checked at extraction.',
            checkedAt: new DateTimeImmutable('now'),
        );
    }

    /**
     * @param list<string> $allowlist
     * @return list<string>
     */
    private function resolveAttributes(array $allowlist): array
    {
        $denylistLower = self::HARD_DENYLIST;
        $filtered = [];

        foreach ($allowlist as $attr) {
            $lower = strtolower($attr);

            if (in_array($lower, $denylistLower, true)) {
                $this->logger->warning('ad_adapter.hard_denylist.dropped', ['attribute' => $attr]);
                continue;
            }

            if (str_contains($lower, 'password') || str_contains($lower, 'securitydescriptor')) {
                $this->logger->warning('ad_adapter.hard_denylist.pattern.dropped', ['attribute' => $attr]);
                continue;
            }

            $filtered[] = $lower;
        }

        if ($filtered === []) {
            throw new RuntimeException(
                'AD allowlist resolved to empty set after hard-denylist filtering. '
                . 'Refusing to query the directory with no attributes.'
            );
        }

        return $filtered;
    }

    /**
     * @param resource|\LDAP\Connection $conn
     * @param list<string>              $attributes
     * @return Generator<RawRecord>
     */
    private function pagedSearch($conn, string $baseDn, string $filter, array $attributes): Generator
    {
        $cookie = '';

        do {
            $result = ldap_search(
                $conn,
                $baseDn,
                $filter,
                $attributes,
                0,
                0,
                -1,
                LDAP_DEREF_NEVER,
                [
                    [
                        'oid' => LDAP_CONTROL_PAGEDRESULTS,
                        'value' => ['size' => self::PAGE_SIZE, 'cookie' => $cookie],
                    ],
                ],
            );

            if ($result === false) {
                throw new RuntimeException('ldap_search failed: ' . ldap_error($conn));
            }

            ldap_parse_result($conn, $result, $errcode, $matcheddn, $errmsg, $referrals, $controls);
            $entries = ldap_get_entries($conn, $result) ?: ['count' => 0];

            for ($i = 0; $i < ($entries['count'] ?? 0); $i++) {
                $entry = $entries[$i];
                $external = $this->extractExternalId($entry);

                $native = [];
                foreach ($attributes as $attr) {
                    if (!isset($entry[$attr])) {
                        continue;
                    }

                    $native[$attr] = $this->flatten($entry[$attr]);
                }

                $native['account_status'] = $this->mapAccountStatus($entry);

                yield new RawRecord(
                    externalId: $external,
                    nativeAttributes: $native,
                    capturedAt: new DateTimeImmutable('now'),
                );
            }

            $cookie = $controls[LDAP_CONTROL_PAGEDRESULTS]['value']['cookie'] ?? '';
        } while ($cookie !== '' && $cookie !== null);
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function extractExternalId(array $entry): string
    {
        if (isset($entry['objectguid'][0])) {
            return bin2hex((string) $entry['objectguid'][0]);
        }

        if (isset($entry['samaccountname'][0])) {
            return (string) $entry['samaccountname'][0];
        }

        return (string) ($entry['dn'] ?? '');
    }

    /**
     * @param mixed $value
     */
    private function flatten($value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        unset($value['count']);

        if (count($value) === 1) {
            return array_values($value)[0];
        }

        return array_values($value);
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function mapAccountStatus(array $entry): string
    {
        $uac = isset($entry['useraccountcontrol'][0]) ? (int) $entry['useraccountcontrol'][0] : null;

        if ($uac === null) {
            return 'unknown';
        }

        if (($uac & 0x0002) !== 0) {
            return 'disabled';
        }

        if (($uac & 0x0010) !== 0) {
            return 'locked';
        }

        return 'active';
    }
}
