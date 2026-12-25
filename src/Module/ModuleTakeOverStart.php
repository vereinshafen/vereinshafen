<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;
use Vereinshafen\Core\Install\FrontDoor;
use Vereinshafen\Core\Kernel;

/** Starts a take-over and checks failed ones for a changed folder; called by TakeOverListener. */
final class ModuleTakeOverStart
{
    private const float RETRY_SECONDS = 5.0;
    private const float LOCK_SECONDS = 0.2;

    /** A run whose file was not written for this long, or a queue that is not older, counts as going. */
    private const int RUN_SECONDS = 120;
    private const int QUEUE_SECONDS = 10;

    public function __construct(
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        private readonly ModuleStateFile $stateFile,
        private readonly ModuleSourceInterface $source,
        #[Autowire('%kernel.project_dir%/bin/module-takeover')]
        private readonly string $script,
    ) {
    }

    /**
     * Appends the ids to the queue under the lock of modules.json (waiting at most 0.2 s; a locked file returns false),
     * invalidates the OPcache entries of their PHP files when running in a web SAPI (E124), and, where proc_open
     * exists and no run is going, starts `bin/module-takeover` detached (E122, E123).
     *
     * @param list<string> $ids
     */
    public function start(array $ids): bool
    {
        // A module whose folder is not there stays missing; there is nothing to take over.
        $state = $this->stateFile->read();
        $packages = $this->source->packages($state);
        $ids = array_values(array_filter($ids, static fn(string $id): bool => !isset($state->modules[$id]) || isset($packages[$state->modules[$id]->package])));
        if ($ids === []) {
            return true;
        }
        $file = $this->runDir() . '/' . ModuleHold::QUEUE;
        try {
            $appended = $this->stateFile->exclusive(function () use ($ids, $file): bool {
                $queue = ModuleHold::queued($this->kernel->dataDir());
                $new = array_values(array_diff($ids, $queue));
                if ($new !== []) {
                    (new Filesystem())->dumpFile($file, json_encode([...$queue, ...$new], JSON_THROW_ON_ERROR));
                }

                return $new !== [];
            }, self::LOCK_SECONDS);
        } catch (Throwable) {
            return false;
        }
        if ($appended) {
            $this->invalidate($ids);
        }
        if (!$this->running($appended) && function_exists('proc_open')) {
            $this->spawn();
        }

        return true;
    }

    /**
     * For modules that failed a take-over (enabled and faulty): at most every 5 s and in one request at a time,
     * compares the fingerprint of their folder with the one stored in `seen`; starts a run for those that differ.
     *
     * @return list<string> the ids started
     */
    public function retryChanged(): array
    {
        $state = $this->stateFile->read();
        $failed = array_filter($state->modules, static fn(ModuleEntry $entry): bool => $entry->enabled && $entry->faulty !== null);
        if ($failed === []) {
            return [];
        }
        $file = $this->runDir() . '/takeover-retry.json';
        $lock = @fopen($file . '.lock', 'c');
        if ($lock === false) {
            return [];
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return [];
            }
            $last = json_decode((string) @file_get_contents($file), true);
            $time = is_array($last) ? ($last['time'] ?? null) : null;
            if ((is_float($time) || is_int($time)) && microtime(true) - $time < self::RETRY_SECONDS) {
                return [];
            }
            $packages = $this->source->packages($state);
            $prints = [];
            $changed = [];
            foreach ($failed as $id => $entry) {
                $package = $packages[$entry->package] ?? null;
                if ($package === null) {
                    continue;
                }
                try {
                    $prints[$entry->package] = $package->fingerprint();
                } catch (Throwable) {
                    continue;
                }
                if (($state->seen[$entry->package] ?? null) !== $prints[$entry->package]) {
                    $changed[] = (string) $id;
                }
            }
            (new Filesystem())->dumpFile($file, json_encode(['time' => microtime(true), 'fingerprints' => $prints], JSON_THROW_ON_ERROR));
        } catch (Throwable) {
            return [];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $changed !== [] && $this->start($changed) ? $changed : [];
    }

    /** Advances a queued run by one step (for the cron address); a failure of the step is the run's own business. */
    public function advanceQueued(): void
    {
        if (ModuleHold::queued($this->kernel->dataDir()) === []) {
            return;
        }
        try {
            (ModuleTakeOver::ofApplication($this->kernel->getProjectDir(), FrontDoor::takeOverConfig($this->kernel->getProjectDir(), $_SERVER + $_ENV)))->advance();
        } catch (Throwable) {
            // The next call tries again.
        }
    }

    /** Whether a process has the run: its file was written lately, or the queue was just written by another request. */
    private function running(bool $appended): bool
    {
        clearstatcache();
        $run = @filemtime($this->runDir() . '/takeover.json');
        if ($run !== false && time() - $run < self::RUN_SECONDS) {
            return true;
        }
        $queue = @filemtime($this->runDir() . '/' . ModuleHold::QUEUE);

        return !$appended && $queue !== false && time() - $queue < self::QUEUE_SECONDS;
    }

    private function spawn(): void
    {
        $php = (new PhpExecutableFinder())->find();
        $url = $this->databaseUrl();
        if ($php === false || $url === '') {
            return;
        }
        $environment = [...getenv(), 'APP_ENV' => $this->kernel->getEnvironment(), 'APP_DEBUG' => $this->kernel->isDebug() ? '1' : '0', 'VEREINSHAFEN_DATA_DIR' => $this->kernel->dataDir(), 'DATABASE_URL' => $url];
        $null = ['file', '/dev/null', 'r+'];
        $process = @proc_open(
            ['setsid', 'sh', '-c', 'exec "$0" "$@" </dev/null >/dev/null 2>&1 &', $php, $this->script],
            [0 => $null, 1 => $null, 2 => $null],
            $pipes,
            $this->kernel->getProjectDir(),
            $environment
        );
        if (is_resource($process)) {
            // The shell has put the program into the background and ends at once.
            proc_close($process);
        }
    }

    /** @param list<string> $ids */
    private function invalidate(array $ids): void
    {
        if (PHP_SAPI === 'cli' || !function_exists('opcache_invalidate')) {
            return;
        }
        try {
            $state = $this->stateFile->read();
            $packages = $this->source->packages($state);
            foreach ($ids as $id) {
                $package = $packages[$state->modules[$id]->package ?? ''] ?? null;
                if ($package === null) {
                    continue;
                }
                foreach ((new Finder())->files()->name('*.php')->in($package->path) as $php) {
                    @opcache_invalidate($php->getPathname(), true);
                }
            }
        } catch (Throwable) {
            // The files are seen as changed after a while anyway.
        }
    }

    /** DATABASE_URL as this request has it; the child boots its kernels with it. */
    private function databaseUrl(): string
    {
        $url = $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL');

        return is_string($url) ? $url : '';
    }

    private function runDir(): string
    {
        return $this->kernel->dataDir() . '/run';
    }
}
