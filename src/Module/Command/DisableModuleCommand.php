<?php

namespace Vereinshafen\Module\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Vereinshafen\Module\EnabledModulesFile;

#[AsCommand(name: 'app:module:disable', description: 'Disables a module without loading the modules')]
final class DisableModuleCommand extends Command
{
    public function __construct(private readonly EnabledModulesFile $enabledModulesFile)
    {
        parent::__construct();
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument('Id of the module')]
        string $id
    ): int {
        if (!$this->enabledModulesFile->disable($id)) {
            $output->writeln('Das Modul ' . $id . ' ist nicht eingeschaltet.');

            return Command::FAILURE;
        }

        $output->writeln('Das Modul ' . $id . ' ist ausgeschaltet.');

        return Command::SUCCESS;
    }
}
