<?php

declare(strict_types=1);

namespace Agent\Console;

use Agent\Vault\VaultWriterInterface;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'agent:enroll', description: 'One-time enrollment: exchange a token for client cert and tenant wrapping key.')]
final class EnrollCommand extends Command
{
    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly VaultWriterInterface $vault,
        private readonly LoggerInterface $logger,
        private readonly string $enrollmentEndpoint,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('token', null, InputOption::VALUE_REQUIRED, 'One-time enrollment token issued by the SaaS.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $token = $input->getOption('token');
        if (!is_string($token) || $token === '') {
            $output->writeln('<error>--token is required.</error>');
            return Command::INVALID;
        }

        $output->writeln('<info>Enrolling with SaaS Gateway...</info>');

        $response = $this->httpClient->request('POST', $this->enrollmentEndpoint, [
            'json' => ['token' => $token],
            'http_errors' => true,
            'connect_timeout' => 10,
            'timeout' => 60,
        ]);

        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        foreach (['tenant_id', 'agent_id', 'client_cert_pem', 'client_key_pem', 'tenant_key_id', 'tenant_wrapping_public_key_pem'] as $field) {
            if (empty($payload[$field])) {
                $output->writeln(sprintf('<error>Enrollment response missing %s.</error>', $field));
                return Command::FAILURE;
            }
        }

        $this->vault->put('kcc-agent/identity/tenant_id', (string) $payload['tenant_id']);
        $this->vault->put('kcc-agent/identity/agent_id', (string) $payload['agent_id']);
        $this->vault->put('kcc-agent/mtls/client_cert_pem', (string) $payload['client_cert_pem']);
        $this->vault->put('kcc-agent/mtls/client_key_pem', (string) $payload['client_key_pem']);
        $this->vault->put('kcc-agent/kms/tenant_key_id', (string) $payload['tenant_key_id']);
        $this->vault->put('kcc-agent/kms/tenant_wrapping_public_key_pem', (string) $payload['tenant_wrapping_public_key_pem']);

        $this->logger->info('agent.enroll.success', [
            'tenant_id' => $payload['tenant_id'],
            'agent_id' => $payload['agent_id'],
            'tenant_key_id' => $payload['tenant_key_id'],
        ]);

        $output->writeln('<info>Enrollment complete. Materials stored in OS vault.</info>');

        return Command::SUCCESS;
    }
}
