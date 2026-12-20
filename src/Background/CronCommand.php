<?php

namespace Vereinshafen\Core\Background;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'vereinshafen:cron', description: 'Runs the due scheduled tasks and handles the queued messages')]
final class CronCommand extends Command implements SignalableCommandInterface
{
    public function __construct(private readonly CronRunner $runner)
    {
        parent::__construct();
    }

    /** @return list<int> */
    public function getSubscribedSignals(): array
    {
        return function_exists('pcntl_signal') ? [SIGTERM, SIGINT, SIGQUIT] : [];
    }

    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        $this->runner->stop();

        return false;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->runner->run()) {
            $output->writeln('Another run is active.', OutputInterface::VERBOSITY_VERBOSE);
        }

        return Command::SUCCESS;
    }
}
