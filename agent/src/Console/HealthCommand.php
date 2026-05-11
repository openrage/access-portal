<?php

declare(strict_types=1);

namespace Agent\Console;

use Agent\Sources\SourceAdapterInterface;
use Agent\Transport\DeadLetterQueue;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use PDO;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'agent:health', description: 'Print source health, last run per source, DLQ depth, and gateway reachability.')]
final class HealthCommand extends Command
{
    /**
     * @param array<string, SourceAdapterInterface> $adapters Keyed by source_id.
     */
    public function __construct(
        private readonly array $adapters,
        private readonly DeadLetterQueue $dlq,
        private readonly PDO $sqlite,
        private readonly ClientInterface $httpClient,
        private readonly string $gatewayHealthUrl,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<comment>Source health</comment>');
        $sourceTable = new Table($output);
        $sourceTable->setHeaders(['source_id', 'state', 'message']);

        foreach ($this->adapters as $sourceId => $adapter) {
            $h = $adapter->healthCheck();
            $sourceTable->addRow([$sourceId, $h->state, $h->message]);
        }
        $sourceTable->render();

        $output->writeln('');
        $output->writeln('<comment>Last run per source</comment>');
        $runTable = new Table($output);
        $runTable->setHeaders(['source_id', 'last_started_at', 'status', 'record_count']);

        $stmt = $this->sqlite->query(
            'SELECT source_id, started_at, status, record_count FROM run_history r1 '
            . 'WHERE started_at = (SELECT MAX(started_at) FROM run_history r2 WHERE r2.source_id = r1.source_id) '
            . 'ORDER BY source_id'
        );

        if ($stmt !== false) {
            while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                $runTable->addRow([
                    (string) $row['source_id'],
                    (string) $row['started_at'],
                    (string) $row['status'],
                    (string) ($row['record_count'] ?? ''),
                ]);
            }
        }
        $runTable->render();

        $output->writeln('');
        $output->writeln(sprintf('<comment>DLQ depth:</comment> %d', $this->dlq->depth()));

        $output->writeln('');
        $output->writeln('<comment>Gateway reachability</comment>');

        try {
            $resp = $this->httpClient->request('GET', $this->gatewayHealthUrl, [
                'connect_timeout' => 5,
                'timeout' => 10,
                'http_errors' => false,
            ]);
            $output->writeln(sprintf('  %s -> HTTP %d', $this->gatewayHealthUrl, $resp->getStatusCode()));
        } catch (GuzzleException $e) {
            $output->writeln(sprintf('  <error>%s -> %s</error>', $this->gatewayHealthUrl, $e->getMessage()));
        }

        return Command::SUCCESS;
    }
}
