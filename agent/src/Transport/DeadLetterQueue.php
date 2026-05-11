<?php

declare(strict_types=1);

namespace Agent\Transport;

use Agent\Pipeline\Envelope;
use DateTimeImmutable;
use Generator;
use PDO;
use Psr\Log\LoggerInterface;

final class DeadLetterQueue
{
    public function __construct(
        private readonly PDO $sqlite,
        private readonly LoggerInterface $logger,
    ) {
        $this->ensureSchema();
    }

    public function park(Envelope $envelope, string $reason): void
    {
        $stmt = $this->sqlite->prepare(
            'INSERT INTO dlq (run_id, source_id, source_type, schema_version, parked_at, reason, envelope_json) '
            . 'VALUES (:run_id, :source_id, :source_type, :schema_version, :parked_at, :reason, :envelope_json)'
        );

        $stmt->execute([
            'run_id'         => $envelope->runId,
            'source_id'      => $envelope->sourceId,
            'source_type'    => $envelope->sourceType,
            'schema_version' => $envelope->schemaVersion,
            'parked_at'      => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s\Z'),
            'reason'         => $reason,
            'envelope_json'  => json_encode($envelope->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);

        $this->logger->error('dlq.parked', [
            'run_id' => $envelope->runId,
            'source_id' => $envelope->sourceId,
            'reason' => $reason,
        ]);
    }

    /**
     * @return Generator<array{id:int, run_id:string, source_id:string, source_type:string, schema_version:string, parked_at:string, reason:string}>
     */
    public function list(): iterable
    {
        $stmt = $this->sqlite->query(
            'SELECT id, run_id, source_id, source_type, schema_version, parked_at, reason '
            . 'FROM dlq ORDER BY parked_at DESC'
        );

        if ($stmt === false) {
            return;
        }

        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            yield $row;
        }
    }

    public function depth(): int
    {
        $stmt = $this->sqlite->query('SELECT COUNT(*) FROM dlq');
        return $stmt === false ? 0 : (int) $stmt->fetchColumn();
    }

    private function ensureSchema(): void
    {
        $this->sqlite->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dlq (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                run_id          TEXT NOT NULL,
                source_id       TEXT NOT NULL,
                source_type     TEXT NOT NULL,
                schema_version  TEXT NOT NULL,
                parked_at       TEXT NOT NULL,
                reason          TEXT NOT NULL,
                envelope_json   TEXT NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_dlq_parked_at ON dlq(parked_at);
            CREATE INDEX IF NOT EXISTS idx_dlq_source ON dlq(source_id);
        SQL);
    }
}
