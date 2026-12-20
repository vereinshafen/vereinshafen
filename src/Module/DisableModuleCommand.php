<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'vereinshafen:module:disable', description: 'Switches a module off')]
final class DisableModuleCommand extends Command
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
            $status = $this->manager->disable((string) $input->getArgument('id'));
        } catch (ModuleNotFoundException|ModuleDependencyException|CoreModuleSwitchException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('"%s" is off.', $status->id));

        return Command::SUCCESS;
    }
}
