<?php

namespace Vereinshafen\Settings\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

#[AsCommand(name: 'app:check-settings', description: 'Checks the settings that come from environment variables')]
final class CheckSettingsCommand extends Command
{
    // A missing APP_SECRET stops here: Symfony names the variable itself.
    public function __construct(
        #[Autowire(env: 'APP_SECRET')]
        private readonly string $appSecret,
        private readonly Connection $connection
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $status = Command::SUCCESS;

        if ($this->appSecret === '') {
            $output->writeln('APP_SECRET ist leer.');
            $status = Command::FAILURE;
        }

        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (Throwable) {
            $output->writeln('DATABASE_URL ist nicht gesetzt oder die Datenbank ist damit nicht erreichbar.');
            $status = Command::FAILURE;
        }

        return $status;
    }
}
