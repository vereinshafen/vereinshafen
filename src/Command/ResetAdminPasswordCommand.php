<?php

namespace Vereinshafen\Core\Command;

use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vereinshafen\Core\Security\AdminPassword;
use Vereinshafen\Core\Security\NoAdministrator;

#[AsCommand(name: 'vereinshafen:admin:reset-password', description: 'Sets a new password for the administrator')]
final class ResetAdminPasswordCommand extends Command
{
    public function __construct(private readonly AdminPassword $passwords)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$input->isInteractive()) {
            $io->error('The command asks for the password and needs an interactive terminal.');

            return Command::FAILURE;
        }

        $new = $this->ask($io, 'New password');
        $repeat = $this->ask($io, 'New password again');
        if ($new !== $repeat) {
            $io->error('The two entries differ.');

            return Command::FAILURE;
        }

        try {
            $this->passwords->reset($new);
        } catch (NoAdministrator) {
            $io->error('There is no administrator yet; run the setup first.');

            return Command::FAILURE;
        } catch (InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success('The password of the administrator is changed.');

        return Command::SUCCESS;
    }

    private function ask(SymfonyStyle $io, string $label): string
    {
        $question = (new Question($label))->setHidden(true)->setHiddenFallback(false);

        return (string) $io->askQuestion($question);
    }
}
