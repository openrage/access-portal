<?php

declare(strict_types=1);

namespace Agent\Sources\Csv;

use Agent\Sources\HealthStatus;
use Agent\Sources\RawRecord;
use Agent\Sources\SourceAdapterInterface;
use Agent\Sources\SourceCapabilities;
use Agent\Sources\SourceConfig;
use DateTimeImmutable;
use Generator;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class Adapter implements SourceAdapterInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    public function discover(): SourceCapabilities
    {
        return new SourceCapabilities(
            sourceType: 'csv',
            supportedAttributes: [],
            supportsIncremental: false,
            supportsPaging: true,
            metadata: ['streaming' => 'fgetcsv'],
        );
    }

    public function extract(SourceConfig $config): iterable
    {
        $params = $config->connectionParams;
        $path = (string) ($params['path'] ?? '');
        $delimiter = (string) ($params['delimiter'] ?? ',');
        $enclosure = (string) ($params['enclosure'] ?? '"');
        $escape = (string) ($params['escape'] ?? '\\');
        $externalIdColumn = (string) ($params['external_id_column'] ?? 'id');

        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('CSV adapter requires a readable file path; got: ' . $path);
        }

        return $this->stream($path, $delimiter, $enclosure, $escape, $externalIdColumn, $config->fieldAllowlist);
    }

    public function healthCheck(): HealthStatus
    {
        return new HealthStatus(
            state: HealthStatus::OK,
            message: 'CSV adapter loaded; per-source file readability checked at extraction.',
            checkedAt: new DateTimeImmutable('now'),
        );
    }

    /**
     * @param list<string> $fieldAllowlist
     * @return Generator<RawRecord>
     */
    private function stream(
        string $path,
        string $delimiter,
        string $enclosure,
        string $escape,
        string $externalIdColumn,
        array $fieldAllowlist,
    ): Generator {
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Failed to open CSV: ' . $path);
        }

        try {
            $header = fgetcsv($fh, 0, $delimiter, $enclosure, $escape);
            if ($header === false) {
                return;
            }

            $headerLower = array_map(static fn ($h): string => strtolower(trim((string) $h)), $header);
            $allowed = array_flip(array_map('strtolower', $fieldAllowlist));

            while (($row = fgetcsv($fh, 0, $delimiter, $enclosure, $escape)) !== false) {
                if ($row === [null]) {
                    continue;
                }

                $native = [];
                $external = '';

                foreach ($headerLower as $i => $col) {
                    $value = $row[$i] ?? null;

                    if ($col === strtolower($externalIdColumn)) {
                        $external = (string) $value;
                    }

                    if (isset($allowed[$col])) {
                        $native[$col] = $value;
                    }
                }

                if ($external === '') {
                    $this->logger->warning('csv_adapter.row_missing_external_id', ['column' => $externalIdColumn]);
                    continue;
                }

                yield new RawRecord(
                    externalId: $external,
                    nativeAttributes: $native,
                    capturedAt: new DateTimeImmutable('now'),
                );
            }
        } finally {
            fclose($fh);
        }
    }
}
