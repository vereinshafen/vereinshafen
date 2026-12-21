<?php

namespace Vereinshafen\Core\Module;

use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Kernel;

/** The parent side of bin/module-process: runs a check, a migration or the reading of a manifest in a process of its own. */
final class ModuleProcess
{
    private const int PROCESS_TIMEOUT = 60;
    private const int REQUEST_LIMIT = 90;
    private const int DESCRIBE_TIMEOUT = 10;

    public function __construct(
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        private readonly ModuleCache $cache,
        private readonly ModuleRunReplay $replay,
        #[Autowire(param: 'vereinshafen.module_process_script')]
        private readonly string $script,
    ) {
    }

    public function describe(InstalledModule $module): ModuleDescription
    {
        if (function_exists('proc_open')) {
            $output = $this->run(['describe', $module->path], new ModuleState(), self::DESCRIBE_TIMEOUT);
            try {
                $data = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new ModuleCheckFailedException(sprintf('The manifest of "%s" could not be read.', $module->package));
            }
        } else {
            // No process can be started: the manifest is read in the request itself.
            try {
                $data = ModuleWork::describe($module->path);
            } catch (Throwable) {
                throw new ModuleCheckFailedException(sprintf('The manifest of "%s" could not be read.', $module->package));
            }
        }
        if (!is_array($data) || !is_string($data['id'] ?? null) || !is_string($data['version'] ?? null) || !is_string($data['bundle'] ?? null)) {
            throw new ModuleCheckFailedException(sprintf('The manifest of "%s" could not be read.', $module->package));
        }

        /** @var class-string $bundle */
        $bundle = $data['bundle'];

        $strings = static fn(mixed $value): array => is_array($value) ? array_values(array_filter($value, is_string(...))) : [];

        return new ModuleDescription(
            $data['id'],
            $data['version'],
            $bundle,
            $strings($data['requires'] ?? null),
            $strings($data['optional'] ?? null),
            is_string($data['name'] ?? null) ? $data['name'] : '',
            is_string($data['description'] ?? null) ? $data['description'] : ''
        );
    }

    /**
     * Builds and warms the cache directory of the candidate; a failed check leaves none.
     * A candidate that equals the live set has its directory in use: it is not deleted, the check runs on it as it is.
     */
    public function check(ModuleState $candidate): void
    {
        $directory = $this->kernel->cacheDirFor($candidate);
        // A result of the run request already built the directory.
        if (!$this->replay->known()) {
            $this->cache->discard($directory);
        }
        try {
            $this->run(['check'], $candidate);
        } catch (ModuleCheckFailedException $e) {
            $this->cache->discard($directory);

            throw $e;
        }
    }

    /**
     * Checks a candidate in which only these core packages are forced on; builds no cache directory the live set could use.
     *
     * @param list<string> $corePackages
     */
    public function trial(ModuleState $candidate, array $corePackages): void
    {
        $this->run(['trial', ...$corePackages], $candidate);
    }

    public function migrate(ModuleState $candidate, string $id): void
    {
        $this->run(['migrate', $id], $candidate);
    }

    /**
     * Compiles the assets with the candidate set (asset-map:compile). The command deletes the manifest, the importmap
     * and the entrypoint files first; when it fails (or is stopped by the time limit) they are put back, a file
     * that did not exist before is removed. The digest files they name are never deleted by the command.
     * A trial puts them back after success as well: the trial set is never the one that goes live.
     */
    public function compileAssets(ModuleState $candidate, bool $trial = false): void
    {
        if ($this->replay->active()) {
            // The run request keeps and restores the files around its own work.
            $this->run($trial ? ['assets', 'trial'] : ['assets'], $candidate);

            return;
        }

        $directory = $this->kernel->getProjectDir() . '/public/assets';
        $filesystem = new Filesystem();
        $keep = $directory . '/.keep-' . bin2hex(random_bytes(4));
        $kept = [];
        foreach (glob($directory . '/{manifest,importmap,entrypoint.*}.json', GLOB_BRACE) ?: [] as $file) {
            $filesystem->copy($file, $keep . '/' . basename($file), true);
            $kept[] = basename($file);
        }
        $restore = static function () use ($directory, $filesystem, $keep, $kept): void {
            foreach (glob($directory . '/{manifest,importmap,entrypoint.*}.json', GLOB_BRACE) ?: [] as $file) {
                if (!in_array(basename($file), $kept, true)) {
                    $filesystem->remove($file);
                }
            }
            foreach ($kept as $name) {
                $filesystem->rename($keep . '/' . $name, $directory . '/' . $name, true);
            }
        };
        try {
            $this->run(['assets'], $candidate);
            if ($trial) {
                $restore();
            }
        } catch (ModuleCheckFailedException $e) {
            $restore();

            throw $e;
        } finally {
            $filesystem->remove($keep);
        }
    }

    /** @param list<string> $arguments */
    private function run(array $arguments, ModuleState $state, int $timeout = self::PROCESS_TIMEOUT): string
    {
        if ($this->replay->active()) {
            // Where no process can be started the browser does the work in a run request.
            return $this->replay->call($arguments[0], array_slice($arguments, 1), $state);
        }

        $php = (new PhpExecutableFinder())->find();
        if ($php === false) {
            throw new ModuleCheckFailedException('PHP was not found to run the check.');
        }

        // Set above the process timeout: waiting for the child counts against the limit of a web request.
        TimeLimit::set(self::REQUEST_LIMIT);
        $environment = [
            'APP_ENV' => $this->kernel->getEnvironment(),
            'APP_DEBUG' => $this->kernel->isDebug() ? '1' : '0',
            'VEREINSHAFEN_DATA_DIR' => $this->kernel->dataDir(),
        ];
        $process = new Process([$php, $this->script, ...$arguments], $this->kernel->getProjectDir(), $environment, $state->toJson(), $timeout);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new ModuleCheckFailedException(sprintf('The check did not finish within %d seconds.', $timeout));
        }
        if ($process->isSuccessful()) {
            return $process->getOutput();
        }

        throw new ModuleCheckFailedException($this->message($process));
    }

    private function message(Process $process): string
    {
        $error = trim($process->getErrorOutput());
        if ($process->getExitCode() === 1 && preg_match('/^\[(?:boot|container|warmup|controllers|mapping|templates|prefix|mail|describe|migrate|assets)\] /m', $error, $match, PREG_OFFSET_CAPTURE) === 1) {
            // Lines of the logger may follow the message.
            $text = (string) preg_replace('/\n\[(?:debug|info|notice|warning|error|critical)\] .*/s', '', substr($error, $match[0][1]));

            return mb_substr(trim($text), 0, 1000);
        }
        // A PHP fatal error ends the process with 255 and a stack trace: only its first line is of use.
        foreach ([$error, trim($process->getOutput())] as $text) {
            foreach (explode("\n", $text) as $line) {
                if (trim($line) !== '') {
                    return mb_substr(trim($line), 0, 1000);
                }
            }
        }

        return sprintf('The check ended with code %d.', (int) $process->getExitCode());
    }
}
