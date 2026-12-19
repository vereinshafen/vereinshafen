<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'vereinshafen:module:list', description: 'Lists the modules and their condition')]
final class ListModulesCommand extends Command
{
    public function __construct(private readonly ModuleManager $manager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rows = [];
        foreach ($this->manager->all() as $status) {
            $rows[] = [$status->id ?? '-', $status->package, $status->version, $status->condition->value, $status->message ?? ''];
        }
        if ($rows === []) {
            $io->writeln('No modules are registered.');

            return Command::SUCCESS;
        }
        $io->table(['Id', 'Package', 'Version', 'Condition', 'Message'], $rows);

        return Command::SUCCESS;
    }
}
