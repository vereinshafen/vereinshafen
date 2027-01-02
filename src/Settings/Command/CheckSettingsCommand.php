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
        #[Autowire(env: 'APP_URL')]
        private readonly string $appUrl,
        private readonly Connection $connection,
        #[Autowire(env: 'MAIL_HOST')]
        private readonly ?string $mailHost,
        #[Autowire(env: 'MAIL_PORT')]
        private readonly ?string $mailPort,
        #[Autowire(env: 'MAIL_SENDER')]
        private readonly ?string $mailSender,
        #[Autowire(env: 'MAIL_VERIFY_CERTIFICATE')]
        private readonly ?string $mailVerifyCertificate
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

        $parts = parse_url($this->appUrl);
        $isOrigin = is_array($parts)
            && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            && ($parts['host'] ?? '') !== ''
            && array_intersect_key($parts, ['path' => 0, 'query' => 0, 'fragment' => 0]) === [];
        if (!$isOrigin) {
            $output->writeln('APP_URL muss eine http- oder https-Adresse ohne Pfad sein, etwa https://verein.example.');
            $status = Command::FAILURE;
        }

        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (Throwable) {
            $output->writeln('DATABASE_URL ist nicht gesetzt oder die Datenbank ist damit nicht erreichbar.');
            $status = Command::FAILURE;
        }

        if (($this->mailHost ?? '') !== '') {
            $port = $this->mailPort ?? '';
            $portRange = ['options' => ['min_range' => 1, 'max_range' => 65535]];
            $validPort = filter_var($port, FILTER_VALIDATE_INT, $portRange);
            if ($port !== '' && $validPort === false) {
                $output->writeln('MAIL_PORT muss eine ganze Zahl von 1 bis 65535 sein.');
                $status = Command::FAILURE;
            }
            if (filter_var($this->mailSender, FILTER_VALIDATE_EMAIL) === false) {
                $output->writeln('MAIL_SENDER fehlt oder ist keine E-Mail-Adresse.');
                $status = Command::FAILURE;
            }
            if (!in_array($this->mailVerifyCertificate ?? '', ['', 'true', 'false'], true)) {
                $output->writeln('MAIL_VERIFY_CERTIFICATE muss true oder false sein.');
                $status = Command::FAILURE;
            }
        }

        return $status;
    }
}
