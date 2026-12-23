<?php

namespace Vereinshafen\Core\SecondFactor;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'vereinshafen:admin:reset-second-factor', description: 'Removes the second factor and the recovery codes of the administrator')]
final class ResetAdminSecondFactorCommand extends Command
{
    public function __construct(private readonly SecondFactor $factors)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $had = $this->factors->has('admin');
        $codes = $this->factors->recoveryCodesLeft('admin');
        $this->factors->resetFor('admin');

        $io->success($had
            ? sprintf('The second factor and %d unused recovery codes of the administrator are removed; the password alone logs in now.', $codes)
            : 'The administrator had no second factor; nothing was removed.');

        return Command::SUCCESS;
    }
}
