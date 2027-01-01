<?php

namespace Vereinshafen\Fixture\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('fixture:ping')]
final class PingCommand
{
    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln('pong');

        return Command::SUCCESS;
    }
}
