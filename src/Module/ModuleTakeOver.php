<?php

namespace Vereinshafen\Core\Module;

use Closure;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Throwable;
use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\Environment\Setting;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Install\DatabaseAccess;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Step\StepProgress;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepsInterface;
use Vereinshafen\Core\Step\StepStatus;

/**
 * The take-over of the modules named in run/takeover-modules.json, as the steps of the run "takeover", each booting at most one kernel:
 * "take:<id>", "check:<id>", "migrate:<id>", "assets:<id>", "finish:<id>" per module.
 * A failure of the first four is kept in run/takeover-attempt.json; the later steps of that module are skipped up to "finish".
 * The ids of a run are fixed in run/takeover-ids.json when it starts, so the queue can shrink while it goes on.
 */
final class ModuleTakeOver implements StepsInterface
{
    private readonly string $dataDir;
    private readonly string $environment;

    /**
     * @param array<string, mixed>                $config    values of .env.local.php or the environment
     * @param Closure(?ModuleState, bool): Kernel $kernels   makes the kernels of the steps
     * @param string                              $delivered the folder of the delivered modules
     */
    public function __construct(private readonly string $projectDir, private readonly array $config, private readonly Closure $kernels, private readonly string $delivered)
    {
        foreach ($config as $name => $value) {
            if (is_string($value)) {
                // Where only one of the two holds the environment (variables_order), the other gets it too.
                // @phpstan-ignore vereinshafen.environmentRead (copies .env.local.php into the environment; reads only to keep a value already set), vereinshafen.environmentRead (same line, the second variable)
                $_SERVER[$name] ??= $_ENV[$name] ?? $value;
                // @phpstan-ignore vereinshafen.environmentRead (copies .env.local.php into the environment; reads only to keep a value already set), vereinshafen.environmentRead (same line, the second variable)
                $_ENV[$name] ??= $_SERVER[$name];
            }
        }
        $this->dataDir = DataDirectory::resolve(Setting::DataDir->in($_SERVER), $projectDir);
        $this->environment = is_string($_SERVER['APP_ENV'] ?? null) ? $_SERVER['APP_ENV'] : 'prod';
    }

    /**
     * The take-over of the application: its own kernel and the folder core-modules.
     *
     * @param array<string, mixed> $config
     */
    public static function ofApplication(string $projectDir, array $config): self
    {
        return new self(
            $projectDir,
            $config,
            static fn(?ModuleState $state, bool $bare): Kernel => new Kernel(is_string($_SERVER['APP_ENV'] ?? null) ? $_SERVER['APP_ENV'] : 'prod', ($_SERVER['APP_DEBUG'] ?? '0') === '1', $state, $bare),
            $projectDir . '/core-modules'
        );
    }

    public function steps(): array
    {
        $ids = $this->readIds($this->dataDir . '/run/takeover-ids.json');
        if ($ids === []) {
            $ids = ModuleHold::queued($this->dataDir);
            if ($ids !== []) {
                $this->writeJson($this->dataDir . '/run/takeover-ids.json', $ids);
            }
        }
        $steps = [];
        foreach ($ids as $id) {
            foreach (['take', 'check', 'migrate', 'assets', 'finish'] as $name) {
                $steps[] = $name . ':' . $id;
            }
        }

        return $steps;
    }

    // @phpstan-ignore vereinshafen.unaskedWrite (the take-over steps of the module process, offered without a login (SEC-20))
    public function work(string $step, ?array $data): ?array
    {
        TimeLimit::set(60);
        [$name, $id] = explode(':', $step, 2);
        $attempt = $this->attempt($id);
        if ($name !== 'take' && $name !== 'finish' && (isset($attempt['error']) || isset($attempt['gone']))) {
            return null;
        }

        if ($name === 'finish') {
            $this->finish($id, $attempt);

            return null;
        }
        try {
            match ($name) {
                'take' => $this->take($id),
                'check' => $this->check($id),
                'migrate' => $this->migrate($id),
                default => $this->assets($id),
            };
        } catch (Throwable $e) {
            $this->setAttempt($id, ['error' => $e->getMessage()] + $this->attempt($id));
        }

        return null;
    }

    /** Advances the run "takeover" by one step; a finished run is forgotten. */
    public function advance(): StepProgress
    {
        $connection = DatabaseAccess::connect(Setting::DatabaseUrl->in($this->config));
        $locks = new LockFactory(new DoctrineDbalStore($connection, ['db_table' => 'core__lock']));
        try {
            $run = new StepRun('takeover', $this->dataDir . '/run', $locks);
            $progress = $run->advance($this);
            if ($progress->status === StepStatus::Done) {
                @unlink($this->dataDir . '/run/takeover-ids.json');
                @unlink($this->dataDir . '/run/takeover-attempt.json');
                $run->reset();
            }

            return $progress;
        } finally {
            $connection->close();
        }
    }

    private function take(string $id): void
    {
        $file = $this->stateFile();
        $kernel = $this->kernel(null, true);
        $kernel->boot();
        $intake = $kernel->getContainer()->get(ModuleIntake::class);
        assert($intake instanceof ModuleIntake);
        (new Filesystem())->mkdir($this->dataDir . '/modules');
        $file->exclusive(function () use ($file, $intake, $kernel, $id): void {
            $state = $file->read();
            $entry = $state->modules[$id] ?? throw new RuntimeException(sprintf('There is no module "%s".', $id));
            $attempt = ['old' => $kernel->cacheDirFor($state->with($entry->asMissing(true)))];
            $package = $this->source()->packages($state)[$entry->package] ?? null;
            if ($package === null) {
                // The folder is gone (replaced by deleting and copying, or deleted): nothing to take over, nothing is broken.
                $this->setAttempt($id, ['gone' => '1']);

                return;
            }
            try {
                $attempt['seen'] = $package->fingerprint();
            } catch (Throwable) {
                $attempt['seen'] = '';
            }
            // The version of the folder being taken over, for the mail even when the intake fails.
            try {
                $attempt['version'] = explode('@', $package->reference(), 2)[0];
            } catch (Throwable) {
                $attempt['version'] = '';
            }
            $this->setAttempt($id, $attempt);

            $state = $intake->take($state, $id);
            // The intake describes the module anew; what the mail remembers stays.
            $state = $state->with($state->modules[$id]->notifiedFor($entry->notified));
            $attempt['seen'] = $state->seen[$entry->package] ?? $attempt['seen'];
            $attempt['version'] = $state->modules[$id]->installedVersion;
            $this->setAttempt($id, $attempt);
            $file->write($state);
        });
    }

    /** The set with the module switched on is checked in a fresh cache directory; held modules of the queue are left out. */
    private function check(string $id): void
    {
        $candidate = $this->candidate($id);
        $kernel = $this->kernel($candidate, false);
        $filesystem = new Filesystem();
        $filesystem->remove($kernel->cacheDirFor($candidate));
        try {
            ModuleWork::check($kernel, $candidate);
        } catch (Throwable $e) {
            $filesystem->remove($kernel->cacheDirFor($candidate));

            throw $e;
        }
    }

    private function migrate(string $id): void
    {
        ModuleWork::migrate($this->kernel(ModuleDecisions::withOnly($this->stateFile()->read(), []), true), $id);
    }

    private function assets(string $id): void
    {
        $state = $this->stateFile()->read();
        $package = $this->source()->packages($state)[$state->modules[$id]->package ?? ''] ?? null;
        if ($this->environment === 'prod' && $package !== null && is_dir($package->path . '/assets')) {
            ModuleWork::compileAssetsKeeping($this->kernel($this->candidate($id), false), false);
        }
    }

    /**
     * Writes the module switched on, or held and faulty with the message; retires the old cache directory,
     * takes the id out of the queue and, after a failure, sends the failure mail.
     *
     * @param array<string, string> $attempt
     */
    private function finish(string $id, array $attempt): void
    {
        $file = $this->stateFile();
        $kernel = $this->kernel(null, true);
        $kernel->boot();
        $file->exclusive(function () use ($file, $kernel, $id, $attempt): void {
            $state = $file->read();
            $entry = $state->modules[$id] ?? null;
            if ($entry !== null && !isset($attempt['gone'])) {
                $message = $attempt['error'] ?? null;
                if ($message === null) {
                    $state = $state->with($entry->switched(true)->asMissing(false));
                } else {
                    $state = $state->with($entry->asHeldFaulty($message));
                    if (isset($attempt['seen'])) {
                        $state = $state->withSeen([...$state->seen, $entry->package => $attempt['seen']]);
                    }
                    try {
                        $mail = $kernel->getContainer()->get(TakeOverMail::class);
                        assert($mail instanceof TakeOverMail);
                        $state = $mail->notify($state, $id, ($attempt['version'] ?? '') !== '' ? $attempt['version'] : $entry->installedVersion, $message);
                    } catch (Throwable) {
                        // The module stays held and faulty; the mail is tried again with the next failure.
                    }
                }
                $file->write($state);
            }
            if (isset($attempt['old'])) {
                (new ModuleCache($kernel))->retire($attempt['old']);
            }
            $queue = array_values(array_diff(ModuleHold::queued($this->dataDir), [$id]));
            if ($queue === []) {
                @unlink($this->queueFile());
            } else {
                $this->writeJson($this->queueFile(), $queue);
            }
        });
        $this->setAttempt($id, null);
    }

    private function candidate(string $id): ModuleState
    {
        $state = $this->stateFile()->read();
        $entry = $state->modules[$id] ?? throw new RuntimeException(sprintf('There is no module "%s".', $id));
        foreach (ModuleHold::queued($this->dataDir) as $other) {
            if ($other !== $id && isset($state->modules[$other])) {
                $state = $state->with($state->modules[$other]->switched(false));
            }
        }

        return $state->with($entry->switched(true)->asMissing(false));
    }

    /** @return array<string, string> */
    private function attempt(string $id): array
    {
        $all = $this->readJson($this->dataDir . '/run/takeover-attempt.json');
        $one = $all[$id] ?? [];

        return is_array($one) ? array_filter($one, is_string(...)) : [];
    }

    /** @param array<string, string>|null $attempt null forgets it */
    private function setAttempt(string $id, ?array $attempt): void
    {
        $file = $this->dataDir . '/run/takeover-attempt.json';
        $all = $this->readJson($file);
        if ($attempt === null) {
            unset($all[$id]);
        } else {
            $all[$id] = $attempt;
        }
        $this->writeJson($file, $all);
    }

    /** @return list<string> */
    private function readIds(string $file): array
    {
        return array_values(array_filter($this->readJson($file), is_string(...)));
    }

    /** @return array<mixed> */
    private function readJson(string $file): array
    {
        $json = @file_get_contents($file);
        $data = $json === false ? null : json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    /** @param array<mixed> $data */
    private function writeJson(string $file, array $data): void
    {
        (new Filesystem())->dumpFile($file, json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function queueFile(): string
    {
        return $this->dataDir . '/run/' . ModuleHold::QUEUE;
    }

    private function stateFile(): ModuleStateFile
    {
        return new ModuleStateFile($this->dataDir . '/modules.json');
    }

    private function source(): FolderModuleSource
    {
        return new FolderModuleSource($this->delivered, $this->dataDir . '/modules');
    }

    private function kernel(?ModuleState $state, bool $bare): Kernel
    {
        return ($this->kernels)($state, $bare);
    }
}
