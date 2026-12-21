<?php

namespace Vereinshafen\Core\Backup;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Symfony\Component\Lock\Store\FlockStore;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepStatus;

#[AsCommand(name: 'vereinshafen:backup:create', description: 'Writes the database and the data directory into one .tar.gz archive')]
final class BackupCreateCommand extends Command
{
    private const int BUSY_SECONDS = 70;

    public function __construct(
        private readonly BackupWriter $writer,
        private readonly BackupFolder $folder,
        private readonly Connection $connection,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('output', null, InputOption::VALUE_REQUIRED, 'The file to write instead of <data dir>/backups/vereinshafen-backup-<date>.tar.gz');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $option = $input->getOption('output');
        $archive = is_string($option) && $option !== '' ? $option : $this->folder->newArchive();

        // One command at a time, until this process ends; the lock is released by the system when it dies.
        $locks = $this->kernel->dataDir() . '/locks';
        (new Filesystem())->mkdir($locks);
        $lock = (new LockFactory(new FlockStore($locks)))->createLock('vereinshafen-backup-command');
        if (!$lock->acquire()) {
            $io->error('Another backup command is running.');

            return Command::FAILURE;
        }

        try {
            return $this->makeBackup($io, $archive);
        } finally {
            $lock->release();
        }
    }

    private function makeBackup(SymfonyStyle $io, string $archive): int
    {
        // A command always makes a new backup: the state of an earlier run is not continued.
        $runDir = $this->kernel->dataDir() . '/run';
        @unlink($runDir . '/backup-command.json');
        $run = new StepRun('backup-command', $runDir, new LockFactory(new DoctrineDbalStore($this->connection, ['db_table' => 'core__lock'])));
        $writer = $this->writer->forArchive($archive);

        $deadline = microtime(true) + self::BUSY_SECONDS;
        do {
            $progress = $run->advance($writer);
            if ($progress->status === StepStatus::Failed) {
                $io->error(sprintf('The step "%s" failed: %s', $progress->step, $progress->error));

                return Command::FAILURE;
            }
            if ($progress->status === StepStatus::Busy) {
                if (microtime(true) > $deadline) {
                    $io->error('Another backup is running.');

                    return Command::FAILURE;
                }
                usleep(500_000);
            }
        } while ($progress->status !== StepStatus::Done);

        $io->success('Backup written: ' . $archive);

        return Command::SUCCESS;
    }
}
