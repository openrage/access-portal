<?php

declare(strict_types=1);

namespace Agent\Sources\Rest;

use Agent\Sources\HealthStatus;
use Agent\Sources\RawRecord;
use Agent\Sources\SourceAdapterInterface;
use Agent\Sources\SourceCapabilities;
use Agent\Sources\SourceConfig;
use Agent\Vault\CredentialResolverInterface;
use DateTimeImmutable;
use Generator;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class Adapter implements SourceAdapterInterface
{
    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly CredentialResolverInterface $credentialResolver,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function discover(): SourceCapabilities
    {
        return new SourceCapabilities(
            sourceType: 'rest',
            supportedAttributes: [],
            supportsIncremental: true,
            supportsPaging: true,
            metadata: ['paging_modes' => ['cursor', 'page', 'link_header']],
        );
    }

    public function extract(SourceConfig $config): iterable
    {
        $params = $config->connectionParams;
        $baseUrl = (string) ($params['base_url'] ?? '');
        $endpoint = (string) ($params['endpoint'] ?? '');
        $recordsPath = (string) ($params['records_path'] ?? 'data');
        $cursorPath = (string) ($params['cursor_path'] ?? 'next_cursor');
        $cursorParam = (string) ($params['cursor_param'] ?? 'cursor');
        $externalIdField = (string) ($params['external_id_field'] ?? 'id');
        $authMode = (string) ($params['auth_mode'] ?? 'bearer');

        if ($baseUrl === '' || $endpoint === '') {
            throw new RuntimeException('REST adapter requires base_url and endpoint in connection_params.');
        }

        $credential = $this->credentialResolver->resolve($config->credentialRef);
        $headers = $this->buildAuthHeaders($authMode, $credential->username, $credential->secret);

        return $this->paginate(
            $baseUrl,
            $endpoint,
            $headers,
            $recordsPath,
            $cursorPath,
            $cursorParam,
            $externalIdField,
            $config->fieldAllowlist,
        );
    }

    public function healthCheck(): HealthStatus
    {
        return new HealthStatus(
            state: HealthStatus::OK,
            message: 'REST adapter loaded; live endpoint reachability is checked at extraction.',
            checkedAt: new DateTimeImmutable('now'),
        );
    }

    /**
     * @param array<string, string> $headers
     * @param list<string>          $fieldAllowlist
     * @return Generator<RawRecord>
     */
    private function paginate(
        string $baseUrl,
        string $endpoint,
        array $headers,
        string $recordsPath,
        string $cursorPath,
        string $cursorParam,
        string $externalIdField,
        array $fieldAllowlist,
    ): Generator {
        $allowed = array_flip(array_map('strtolower', $fieldAllowlist));
        $cursor = null;

        do {
            $url = (string) UriResolver::resolve(new Uri($baseUrl), new Uri($endpoint));
            $query = $cursor !== null ? [$cursorParam => $cursor] : [];

            $response = $this->httpClient->request('GET', $url, [
                'headers' => $headers,
                'query' => $query,
                'http_errors' => true,
                'connect_timeout' => 10,
                'timeout' => 60,
            ]);

            $body = (string) $response->getBody();
            $decoded = json_decode($body, true);

            if (!is_array($decoded)) {
                throw new RuntimeException('REST adapter received non-JSON response from ' . $url);
            }

            $records = $this->dig($decoded, $recordsPath);
            if (!is_array($records)) {
                $this->logger->warning('rest_adapter.records_path_missing', ['path' => $recordsPath]);
                $records = [];
            }

            foreach ($records as $rec) {
                if (!is_array($rec)) {
                    continue;
                }

                $external = isset($rec[$externalIdField]) ? (string) $rec[$externalIdField] : '';
                if ($external === '') {
                    $this->logger->warning('rest_adapter.record_missing_external_id', ['field' => $externalIdField]);
                    continue;
                }

                $native = [];
                foreach ($rec as $k => $v) {
                    if (isset($allowed[strtolower((string) $k)])) {
                        $native[(string) $k] = $v;
                    }
                }

                yield new RawRecord(
                    externalId: $external,
                    nativeAttributes: $native,
                    capturedAt: new DateTimeImmutable('now'),
                );
            }

            $next = $this->dig($decoded, $cursorPath);
            $cursor = is_string($next) && $next !== '' ? $next : null;
        } while ($cursor !== null);
    }

    /**
     * @param array<string, string> $resolved
     * @return array<string, string>
     */
    private function buildAuthHeaders(string $mode, string $username, string $secret): array
    {
        return match ($mode) {
            'bearer' => ['Authorization' => 'Bearer ' . $secret, 'Accept' => 'application/json'],
            'basic'  => ['Authorization' => 'Basic ' . base64_encode($username . ':' . $secret), 'Accept' => 'application/json'],
            'header' => [$username => $secret, 'Accept' => 'application/json'],
            default  => throw new RuntimeException('REST adapter: unsupported auth_mode ' . $mode),
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function dig(array $data, string $dottedPath): mixed
    {
        if ($dottedPath === '') {
            return $data;
        }

        $cur = $data;
        foreach (explode('.', $dottedPath) as $part) {
            if (!is_array($cur) || !array_key_exists($part, $cur)) {
                return null;
            }
            $cur = $cur[$part];
        }

        return $cur;
    }
}
