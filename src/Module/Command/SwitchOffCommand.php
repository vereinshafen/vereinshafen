<?php

namespace Vereinshafen\Module\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Vereinshafen\Module\EnabledModules;

#[AsCommand(name: 'app:module:switch-off', description: 'Switches a module off without loading the modules')]
final class SwitchOffCommand extends Command
{
    public function __construct(private readonly EnabledModules $enabledModules)
    {
        parent::__construct();
    }

    public function __invoke(OutputInterface $output, #[Argument('Id of the module')] string $id): int
    {
        if (!$this->enabledModules->switchOff($id)) {
            $output->writeln('Das Modul ' . $id . ' ist nicht eingeschaltet.');

            return Command::FAILURE;
        }

        $output->writeln('Das Modul ' . $id . ' ist ausgeschaltet.');

        return Command::SUCCESS;
    }
}
