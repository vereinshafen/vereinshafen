<?php

namespace Vereinshafen\Core\Install;

use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Throwable;
use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\Environment\Setting;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\FolderModuleSource;
use Vereinshafen\Core\Module\ModuleDecisions;
use Vereinshafen\Core\Module\ModuleIntake;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Module\ModuleWork;
use Vereinshafen\Core\Module\TakeOverMail;
use Vereinshafen\Core\Step\StepProgress;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepsInterface;
use Vereinshafen\Core\Step\StepStatus;
use Vereinshafen\Core\Version;

/**
 * What vereinshafen:update runs, as the steps of the run "update", each booting at most one kernel:
 * "core", "modules", "migrate:<id>" per module, "check", "core-check", "trial:<id>" per module that is not a core module, "assets".
 * "core-check" and the trials do nothing when "check" found the whole set running.
 */
final class UpdateRun implements StepsInterface
{
    private const int ATTEMPTS = 3;

    private readonly string $dataDir;
    private readonly string $environment;
    private readonly bool $debug;

    /** @var array{list<string>, list<string>}|null core module ids, other ids */
    private ?array $ids = null;

    /** @param array<string, mixed> $config the values of .env.local.php */
    public function __construct(private readonly string $projectDir, private readonly array $config)
    {
        foreach ($config as $name => $value) {
            // @phpstan-ignore vereinshafen.environmentRead (copies .env.local.php into the environment; reads only to keep a value already set), vereinshafen.environmentRead (same loop, the second variable)
            if (is_string($value) && !isset($_SERVER[$name]) && !isset($_ENV[$name])) {
                $_SERVER[$name] = $_ENV[$name] = $value;
            }
        }
        $this->dataDir = DataDirectory::resolve(Setting::DataDir->in($_SERVER), $projectDir);
        $this->environment = is_string($_SERVER['APP_ENV'] ?? null) ? $_SERVER['APP_ENV'] : 'prod';
        $this->debug = ($_SERVER['APP_DEBUG'] ?? '0') === '1';
    }

    /** @return list<string> */
    public function steps(): array
    {
        [$core, $others] = $this->moduleIds();

        return [
            'core',
            'modules',
            ...array_map(static fn(string $id): string => 'migrate:' . $id, [...$core, ...$others]),
            'check',
            'core-check',
            ...array_map(static fn(string $id): string => 'trial:' . $id, $others),
            'assets',
        ];
    }

    // @phpstan-ignore vereinshafen.unaskedWrite (the update step of the update page, offered without a login (SEC-20))
    public function work(string $step, ?array $data): ?array
    {
        TimeLimit::set(60);
        $file = new ModuleStateFile($this->dataDir . '/modules.json');
        switch (true) {
            case $step === 'core':
                @unlink($this->failedMarker());
                @unlink($this->dataDir . '/run/update-failures.json');
                @unlink($this->changedFile());
                $file->exclusive(fn() => ModuleWork::migrate($this->kernel(new ModuleState(), true), 'core'));
                break;
            case $step === 'modules':
                $kernel = $this->kernel(null, true);
                $kernel->boot();
                $intake = $kernel->getContainer()->get(ModuleIntake::class);
                assert($intake instanceof ModuleIntake);
                (new Filesystem())->mkdir($this->dataDir . '/modules');
                $file->exclusive(function () use ($file, $intake): void {
                    $lines = [];
                    $before = $file->read();
                    $after = $intake->takeAll($before, $lines);
                    $file->write($after);
                    (new Filesystem())->dumpFile($this->changedFile(), json_encode(ModuleIntake::changed($before, $after), JSON_THROW_ON_ERROR));
                });
                break;
            case str_starts_with($step, 'migrate:'):
                $id = substr($step, 8);
                $state = $file->read();
                $entry = $state->modules[$id] ?? null;
                $package = $this->source()->packages($state)[$entry->package ?? ''] ?? null;
                if ($entry !== null && !$entry->missing && $package?->misfit() === null) {
                    try {
                        ModuleWork::migrate($this->kernel(ModuleDecisions::withOnly($state, []), true), $id);
                        $this->failures($step, false);
                    } catch (Throwable $e) {
                        // A core module keeps failing the step; another module is marked faulty after its third failure, as the command does.
                        if (in_array($id, $this->moduleIds()[0], true) || $this->failures($step, true) < self::ATTEMPTS) {
                            throw $e;
                        }
                        $this->failures($step, false);
                        $this->fail($file, $id, $e->getMessage());
                    }
                }
                break;
            case $step === 'check':
                $state = $file->read();
                try {
                    $this->check($state);
                } catch (Throwable) {
                    // The steps after this one find the part that fails.
                    $this->mark();
                }
                break;
            case $step === 'core-check':
                if (is_file($this->failedMarker())) {
                    $state = $file->read();
                    $core = ModuleDecisions::coreIds($state, $this->source()->packages($state));
                    try {
                        $this->check(ModuleDecisions::withOnly($state, $core));
                    } catch (Throwable $e) {
                        throw new RuntimeException('The core modules cannot run: ' . $e->getMessage(), 0, $e);
                    }
                }
                break;
            case str_starts_with($step, 'trial:'):
                if (is_file($this->failedMarker())) {
                    $this->trial($file, substr($step, 6));
                }
                break;
            default:
                $state = $file->read();
                ModuleWork::compileAssets($this->kernel($state, false));
        }

        return null;
    }

    /**
     * Advances the run "update" by one step; when done, writes installed.json, removes the state of the run and redirects 303 to $path.
     * Returns the progress while the run goes on.
     */
    public function advance(): StepProgress
    {
        $connection = DatabaseAccess::connect(Setting::DatabaseUrl->in($this->config));
        $locks = new LockFactory(new DoctrineDbalStore($connection, ['db_table' => 'core__lock']));
        try {
            return (new StepRun('update', $this->dataDir . '/run', $locks))->advance($this);
        } finally {
            $connection->close();
        }
    }

    /** Advances by one step; a finished run is closed and answered with a redirect to $path, otherwise the answer is null. */
    public function handle(string $path): ?PlainResponse
    {
        return $this->finish($this->advance(), $path);
    }

    /** A finished run is closed and answered with a redirect to $path, otherwise the answer is null. */
    public function finish(StepProgress $progress, string $path): ?PlainResponse
    {
        if ($progress->status !== StepStatus::Done) {
            return null;
        }
        (new InstalledVersion($this->dataDir))->write(Version::CURRENT);
        @unlink($this->dataDir . '/run/update.json');
        @unlink($this->failedMarker());
        @unlink($this->dataDir . '/run/update-failures.json');
        @unlink($this->changedFile());

        return new PlainResponse(303, ['Location' => FrontDoor::localPath($path)], '');
    }

    /** The whole set is checked in a fresh cache directory; a failure throws. */
    private function check(ModuleState $state): void
    {
        $kernel = $this->kernel($state, false);
        $filesystem = new Filesystem();
        $filesystem->remove($kernel->cacheDirFor($state));
        try {
            ModuleWork::check($kernel, $state);
        } catch (Throwable $e) {
            $filesystem->remove($kernel->cacheDirFor($state));

            throw $e;
        }
    }

    /** A module that does not run in the set of the core modules and those before it is marked faulty; the update goes on. */
    private function trial(ModuleStateFile $file, string $id): void
    {
        $state = $file->read();
        $entry = $state->modules[$id] ?? null;
        if ($entry === null || !in_array($id, ModuleDecisions::running($state), true)) {
            return;
        }
        $core = ModuleDecisions::coreIds($state, $this->source()->packages($state));
        try {
            $this->check(ModuleDecisions::trialSet($state, $core, $this->moduleIds()[1], $id));
        } catch (Throwable $e) {
            $this->fail($file, $id, $e->getMessage());
        }
    }

    /** A module whose folder changed in this update is held and faulty and the administrator is told; another is faulty and off. */
    private function fail(ModuleStateFile $file, string $id, string $message): void
    {
        $changed = in_array($id, $this->readChanged(), true);
        $kernel = $changed ? $this->kernel(null, true) : null;
        $kernel?->boot();
        $file->exclusive(function () use ($file, $id, $message, $kernel): void {
            $state = $file->read();
            if ($kernel !== null) {
                $mail = $kernel->getContainer()->get(TakeOverMail::class);
                assert($mail instanceof TakeOverMail);
                $file->write($mail->hold($state, $id, $message));
            } else {
                $file->write($state->with($state->modules[$id]->asFaulty($message)));
            }
        });
    }

    /** @return list<string> */
    private function readChanged(): array
    {
        $json = @file_get_contents($this->changedFile());
        $ids = $json === false ? [] : json_decode($json, true);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }

    private function changedFile(): string
    {
        return $this->dataDir . '/run/update-changed.json';
    }

    /** @return array{list<string>, list<string>} the ids of the core modules, then of the others, those a module needs first */
    private function moduleIds(): array
    {
        if ($this->ids !== null) {
            return $this->ids;
        }
        $delivered = [];
        $copied = [];
        foreach ($this->source()->packages() as $package) {
            try {
                $manifest = ModuleWork::describe($package->path);
            } catch (Throwable) {
                continue; // the intake reports a folder that cannot be read
            }
            if ($package->delivered) {
                $delivered[$manifest['id']] = [...$manifest['requires'], ...$manifest['optional']];
            } else {
                $copied[$manifest['id']] = [...$manifest['requires'], ...$manifest['optional']];
            }
        }
        foreach (array_keys((new ModuleStateFile($this->dataDir . '/modules.json'))->read()->modules) as $id) {
            if (!isset($delivered[$id])) {
                $copied[$id] ??= [];
            }
        }
        $core = ModuleDecisions::order($delivered);

        return $this->ids = [$core, array_values(array_diff(ModuleDecisions::order($copied), $core))];
    }

    private function source(): FolderModuleSource
    {
        return new FolderModuleSource($this->projectDir . '/core-modules', $this->dataDir . '/modules');
    }

    /** Counts the failed attempts of a step in run/update-failures.json; false clears the count. */
    private function failures(string $step, bool $failed): int
    {
        $file = $this->dataDir . '/run/update-failures.json';
        $json = @file_get_contents($file);
        $counts = $json === false ? [] : json_decode($json, true);
        $counts = is_array($counts) ? $counts : [];
        $count = $failed ? (is_int($counts[$step] ?? null) ? $counts[$step] : 0) + 1 : 0;
        if ($failed) {
            $counts[$step] = $count;
        } else {
            unset($counts[$step]);
        }
        if ($counts === []) {
            @unlink($file);
        } elseif (is_dir($this->dataDir . '/run') || @mkdir($this->dataDir . '/run', 0775, true)) {
            file_put_contents($file, json_encode($counts, JSON_THROW_ON_ERROR));
        }

        return $count;
    }

    private function mark(): void
    {
        if (!is_dir($this->dataDir . '/run')) {
            @mkdir($this->dataDir . '/run', 0775, true);
        }
        file_put_contents($this->failedMarker(), '1');
    }

    private function failedMarker(): string
    {
        return $this->dataDir . '/run/update-check-failed';
    }

    private function kernel(?ModuleState $state, bool $bare): Kernel
    {
        return new Kernel($this->environment, $this->debug, $state, $bare);
    }
}
