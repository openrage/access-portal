<?php

declare(strict_types=1);

namespace Agent\Console;

use Agent\Scheduler\RunScheduler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'agent:run', description: 'Trigger a connector run for diagnostics or one-off extraction.')]
final class RunCommand extends Command
{
    public function __construct(
        private readonly RunScheduler $scheduler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('source', null, InputOption::VALUE_REQUIRED, 'Run a specific source_id only.')
             ->addOption('once', null, InputOption::VALUE_NONE, 'Execute once and exit (skip scheduling loop).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $sourceId = $input->getOption('source');
        $once = (bool) $input->getOption('once');

        if (is_string($sourceId) && $sourceId !== '') {
            $output->writeln(sprintf('<info>Running source %s once.</info>', $sourceId));
            $this->scheduler->runOnce($sourceId);
            return Command::SUCCESS;
        }

        if ($once) {
            $output->writeln('<info>Tick once across all due sources.</info>');
            $this->scheduler->tick();
            return Command::SUCCESS;
        }

        $output->writeln('<info>Entering scheduler loop. Ctrl-C to exit.</info>');
        $this->scheduler->resumePending();

        while (true) {
            $this->scheduler->tick();
            sleep(60);
        }
    }
}
