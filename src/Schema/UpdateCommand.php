<?php

namespace Vereinshafen\Core\Schema;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Vereinshafen\Core\Install\InstalledVersion;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\CoreModuleBrokenException;
use Vereinshafen\Core\Module\ModuleCache;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Module\ModuleUpdater;
use Vereinshafen\Core\Version;

#[AsCommand(name: 'vereinshafen:update', description: 'Runs the schema step of the core and updates the modules and compiles the assets (production)')]
final class UpdateCommand extends Command
{
    public function __construct(
        private readonly MigrationRunner $runner,
        private readonly ModuleUpdater $modules,
        private readonly ModuleStateFile $stateFile,
        private readonly ModuleCache $cache,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%kernel.cache_dir%')]
        private readonly string $cacheDir,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Only a step of the core stops the update; a module that fails is marked faulty.
        // Under the lock of the module state: a second update at the same moment would collide; released before the modules take it.
        $versions = $this->stateFile->exclusive(fn(): array => $this->runner->migrate('core'));
        $io->writeln($versions === [] ? 'Core schema is up to date.' : 'Core migrations run: ' . implode(', ', $versions));

        try {
            $lines = $this->modules->update();
        } catch (CoreModuleBrokenException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        foreach ($lines as $line) {
            $io->writeln($line, OutputInterface::OUTPUT_RAW);
        }

        if ($this->environment === 'prod') {
            $this->retireOldCaches();
            // A new process: this one runs without modules and does not know their assets.
            $php = (new PhpExecutableFinder())->find();
            if ($php === false) {
                $io->error('PHP was not found to compile the assets.');

                return Command::FAILURE;
            }
            $process = new Process([$php, $this->projectDir . '/bin/console', 'asset-map:compile', '--env=prod'], $this->projectDir, null, null, 600);
            $status = $process->run(static fn(string $type, string $buffer) => $output->write($buffer, false, OutputInterface::OUTPUT_RAW));
            if ($status !== 0) {
                return Command::FAILURE;
            }
        }

        (new InstalledVersion($this->kernel->dataDir()))->write(Version::CURRENT);

        return Command::SUCCESS;
    }

    /** Cache directories of earlier versions and module sets (their names carry a hash) are marked; the update removes them after an hour. */
    private function retireOldCaches(): void
    {
        foreach (glob(dirname($this->cacheDir) . '/' . $this->environment . '-*', GLOB_ONLYDIR) ?: [] as $directory) {
            $this->cache->retire($directory);
        }
    }
}
