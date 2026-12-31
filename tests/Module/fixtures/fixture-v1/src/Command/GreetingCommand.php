<?php

namespace Vereinshafen\Fixture\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vereinshafen\Settings\Settings;

#[AsCommand('fixture:greeting')]
final readonly class GreetingCommand
{
    public function __construct(private Settings $settings)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument]
        ?string $value = null
    ): int {
        if ($value !== null) {
            $this->settings->set('fixture.greeting', $value);
        }
        $greeting = $this->settings->get('fixture.greeting');
        if ($greeting !== null) {
            $io->writeln($greeting);
        }

        return Command::SUCCESS;
    }
}
