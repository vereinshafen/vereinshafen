<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'vereinshafen:module:enable', description: 'Switches a module on')]
final class EnableModuleCommand extends Command
{
    public function __construct(private readonly ModuleManager $manager)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Id of the module');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $status = $this->manager->enable((string) $input->getArgument('id'));
        } catch (ModuleNotFoundException|ModuleDependencyException|CoreModuleSwitchException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($status->condition === ModuleCondition::Missing) {
            $io->error(sprintf('"%s" is missing: its folder is not there.', $status->id));

            return Command::FAILURE;
        }
        if ($status->condition !== ModuleCondition::On) {
            $io->error(sprintf('"%s" could not be switched on and stays off%s', $status->id, $status->message === null ? '.' : ': ' . $status->message));

            return Command::FAILURE;
        }
        $io->success(sprintf('"%s" is on.', $status->id));

        return Command::SUCCESS;
    }
}
