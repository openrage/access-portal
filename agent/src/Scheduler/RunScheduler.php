<?php

declare(strict_types=1);

namespace Agent\Scheduler;

use Agent\Pipeline\Envelope;
use Agent\Pipeline\Sanitizer;
use Agent\Pipeline\SdcRecord;
use Agent\Sources\SourceAdapterInterface;
use Agent\Sources\SourceConfig;
use Agent\Transport\DeadLetterQueue;
use Agent\Transport\EncryptedTransport;
use Agent\Transport\GatewayEndpoint;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class RunScheduler
{
    private const MAX_RETRIES = 3;

    private const BASE_BACKOFF_SEC = 5;

    /**
     * @param array<string, array{config: SourceConfig, adapter: SourceAdapterInterface, cron: string}> $sources
     *     Keyed by source_id.
     */
    public function __construct(
        private readonly array $sources,
        private readonly Sanitizer $sanitizer,
        private readonly EncryptedTransport $transport,
        private readonly DeadLetterQueue $dlq,
        private readonly GatewayEndpoint $endpoint,
        private readonly string $tenantId,
        private readonly string $agentId,
        private readonly PDO $sqlite,
        private readonly LoggerInterface $logger,
    ) {
        $this->ensureSchema();
    }

    /**
     * Re-queue any runs that were in_progress when the Agent died. Called once
     * at boot before normal scheduling resumes.
     */
    public function resumePending(): void
    {
        $stmt = $this->sqlite->prepare(
            "UPDATE run_history SET status = 'interrupted', finished_at = :finished "
            . "WHERE status = 'in_progress'"
        );
        $stmt->execute(['finished' => $this->nowIso()]);

        $this->logger->info('scheduler.resume_pending', ['rows_marked' => $stmt->rowCount()]);
    }

    public function tick(): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        foreach ($this->sources as $sourceId => $bundle) {
            if (!$this->isDue($sourceId, $bundle['cron'], $now)) {
                continue;
            }

            $this->executeRun($sourceId, $bundle['config'], $bundle['adapter']);
        }
    }

    public function runOnce(string $sourceId): void
    {
        if (!isset($this->sources[$sourceId])) {
            throw new RuntimeException('Unknown source_id: ' . $sourceId);
        }

        $bundle = $this->sources[$sourceId];
        $this->executeRun($sourceId, $bundle['config'], $bundle['adapter']);
    }

    private function executeRun(string $sourceId, SourceConfig $config, SourceAdapterInterface $adapter): void
    {
        $runId = $this->newUuid();
        $startedAt = $this->nowIso();

        $this->sqlite->prepare(
            'INSERT INTO run_history (run_id, source_id, started_at, status) '
            . "VALUES (:run_id, :source_id, :started_at, 'in_progress')"
        )->execute([
            'run_id' => $runId,
            'source_id' => $sourceId,
            'started_at' => $startedAt,
        ]);

        $attempt = 0;
        $lastError = null;

        while ($attempt < self::MAX_RETRIES) {
            $attempt++;

            try {
                $records = [];
                foreach ($adapter->extract($config) as $raw) {
                    $records[] = $this->sanitizer->sanitize($raw, $config);
                }

                $envelope = Envelope::build(
                    tenantId: $this->tenantId,
                    agentId: $this->agentId,
                    runId: $runId,
                    sourceId: $sourceId,
                    sourceType: $config->sourceType,
                    records: $records,
                );

                $this->transport->send($envelope, $this->endpoint);

                $this->finishRun($runId, 'succeeded', count($records));
                return;
            } catch (Throwable $e) {
                $lastError = $e;
                $this->logger->warning('scheduler.run_attempt.failed', [
                    'run_id' => $runId,
                    'source_id' => $sourceId,
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                ]);

                if ($attempt < self::MAX_RETRIES) {
                    sleep(self::BASE_BACKOFF_SEC * (2 ** ($attempt - 1)));
                }
            }
        }

        $this->finishRun($runId, 'failed', 0, $lastError?->getMessage());

        $this->logger->error('scheduler.run_failed_terminal', [
            'run_id' => $runId,
            'source_id' => $sourceId,
            'error' => $lastError?->getMessage(),
        ]);
    }

    private function finishRun(string $runId, string $status, int $recordCount, ?string $error = null): void
    {
        $stmt = $this->sqlite->prepare(
            'UPDATE run_history SET finished_at = :finished, status = :status, '
            . 'record_count = :rc, error = :err WHERE run_id = :run_id'
        );

        $stmt->execute([
            'finished' => $this->nowIso(),
            'status' => $status,
            'rc' => $recordCount,
            'err' => $error,
            'run_id' => $runId,
        ]);
    }

    private function isDue(string $sourceId, string $cron, DateTimeImmutable $now): bool
    {
        $stmt = $this->sqlite->prepare(
            "SELECT MAX(started_at) FROM run_history WHERE source_id = :source_id AND status IN ('succeeded','in_progress')"
        );
        $stmt->execute(['source_id' => $sourceId]);
        $lastIso = $stmt->fetchColumn();

        $last = is_string($lastIso) && $lastIso !== ''
            ? new DateTimeImmutable($lastIso, new DateTimeZone('UTC'))
            : null;

        return $this->cronMatches($cron, $now, $last);
    }

    /**
     * Minimal 5-field cron evaluator: minute hour day-of-month month day-of-week.
     * Supports *, lists (1,5,15), ranges (1-5), and steps (* /5).
     */
    private function cronMatches(string $cron, DateTimeImmutable $now, ?DateTimeImmutable $last): bool
    {
        $fields = preg_split('/\s+/', trim($cron)) ?: [];
        if (count($fields) !== 5) {
            $this->logger->error('scheduler.invalid_cron', ['cron' => $cron]);
            return false;
        }

        [$min, $hour, $dom, $mon, $dow] = $fields;

        $matches = $this->fieldMatches($min, (int) $now->format('i'), 0, 59)
            && $this->fieldMatches($hour, (int) $now->format('G'), 0, 23)
            && $this->fieldMatches($dom, (int) $now->format('j'), 1, 31)
            && $this->fieldMatches($mon, (int) $now->format('n'), 1, 12)
            && $this->fieldMatches($dow, (int) $now->format('w'), 0, 6);

        if (!$matches) {
            return false;
        }

        if ($last !== null) {
            $diff = $now->getTimestamp() - $last->getTimestamp();
            if ($diff < 60) {
                return false;
            }
        }

        return true;
    }

    private function fieldMatches(string $field, int $value, int $min, int $max): bool
    {
        foreach (explode(',', $field) as $part) {
            $step = 1;
            if (str_contains($part, '/')) {
                [$range, $stepStr] = explode('/', $part, 2);
                $step = max(1, (int) $stepStr);
                $part = $range;
            }

            if ($part === '*') {
                if (($value - $min) % $step === 0) {
                    return true;
                }
                continue;
            }

            if (str_contains($part, '-')) {
                [$a, $b] = explode('-', $part, 2);
                $a = (int) $a;
                $b = (int) $b;
                if ($value >= $a && $value <= $b && (($value - $a) % $step === 0)) {
                    return true;
                }
                continue;
            }

            if ((int) $part === $value) {
                return true;
            }
        }

        return false;
    }

    private function ensureSchema(): void
    {
        $this->sqlite->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS run_history (
                run_id        TEXT PRIMARY KEY,
                source_id     TEXT NOT NULL,
                started_at    TEXT NOT NULL,
                finished_at   TEXT,
                record_count  INTEGER,
                status        TEXT NOT NULL,
                error         TEXT
            );
            CREATE INDEX IF NOT EXISTS idx_run_history_source ON run_history(source_id, started_at DESC);
            CREATE INDEX IF NOT EXISTS idx_run_history_status ON run_history(status);
        SQL);
    }

    private function nowIso(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
    }

    private function newUuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
    }
}
