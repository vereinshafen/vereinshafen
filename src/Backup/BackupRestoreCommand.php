<?php

namespace Vereinshafen\Core\Backup;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Setup\RestoreFolder;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepStatus;

#[AsCommand(name: 'vereinshafen:backup:restore', description: 'Restores an archive of vereinshafen:backup:create into an installation without an administrator')]
final class BackupRestoreCommand extends Command
{
    private const int BUSY_SECONDS = 70;

    public function __construct(
        private readonly BackupReader $reader,
        private readonly RestoreFolder $restoreFolder,
        private readonly Connection $connection,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'The archive to restore');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = $input->getArgument('file');
        $file = is_string($file) ? $file : '';
        if (!is_file($file)) {
            $io->error(sprintf('The file %s does not exist.', $file));

            return Command::FAILURE;
        }

        // A command always restores from the start: the state of an earlier run is not continued.
        $runDir = $this->kernel->dataDir() . '/run';
        @unlink($runDir . '/restore.json');
        // A restore started in the browser and left is not continued after this one.
        $this->restoreFolder->abandon();
        $run = new StepRun('restore', $runDir, new LockFactory(new DoctrineDbalStore($this->connection, ['db_table' => 'core__lock'])));
        $reader = $this->reader->forArchive($file);

        try {
            $reader->steps();
        } catch (RestoreRefusedException|UnsafeArchiveException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $deadline = microtime(true) + self::BUSY_SECONDS;
        do {
            $progress = $run->advance($reader);
            if ($progress->status === StepStatus::Failed) {
                $io->error(sprintf('The step "%s" failed: %s', $progress->step, $progress->error));

                return Command::FAILURE;
            }
            if ($progress->status === StepStatus::Busy) {
                if (microtime(true) > $deadline) {
                    $io->error('Another restore is running.');

                    return Command::FAILURE;
                }
                usleep(500_000);
            }
        } while ($progress->status !== StepStatus::Done);

        $io->success('Backup restored: ' . $file);

        return Command::SUCCESS;
    }
}
