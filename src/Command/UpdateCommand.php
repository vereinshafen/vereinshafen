<?php

namespace Vereinshafen\Core\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Vereinshafen\Core\Schema\MigrationRunner;

#[AsCommand(name: 'vereinshafen:update', description: 'Runs the schema step of the core and compiles the assets (production)')]
final class UpdateCommand extends Command
{
    public function __construct(
        private readonly MigrationRunner $runner,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%kernel.cache_dir%')]
        private readonly string $cacheDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $versions = $this->runner->migrate('core');
        $io->writeln($versions === [] ? 'Core schema is up to date.' : 'Core migrations run: ' . implode(', ', $versions));

        if ($this->environment === 'prod') {
            $this->removeStaleCaches();
            $status = $this->getApplication()?->doRun(new ArrayInput(['command' => 'asset-map:compile']), $output) ?? 1;
            if ($status !== 0) {
                return Command::FAILURE;
            }
        }

        return Command::SUCCESS;
    }

    /** Cache directories of earlier versions (their names carry a hash) are deleted. */
    private function removeStaleCaches(): void
    {
        $parent = dirname($this->cacheDir);
        if (!is_dir($parent)) {
            return;
        }
        $stale = [];
        foreach ((new Finder())->directories()->in($parent)->depth(0)->name('prod*') as $dir) {
            if ($dir->getRealPath() !== realpath($this->cacheDir)) {
                $stale[] = $dir->getPathname();
            }
        }
        (new Filesystem())->remove($stale);
    }
}
