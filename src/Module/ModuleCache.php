<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Kernel;

/**
 * The cache directories of module sets. Never touched: the directory of the
 * calling kernel and the one of the set in modules.json, which web requests use
 * (a console command runs on a kernel without modules and has another one).
 */
final class ModuleCache
{
    private const string MARK = '.retired';
    private const int KEEP_SECONDS = 3600;

    public function __construct(#[Autowire(service: 'kernel')] private readonly Kernel $kernel)
    {
    }

    public function isActive(string $directory): bool
    {
        return in_array($directory, $this->active(), true);
    }

    /** Removes a directory that was built for a trial, unless it is an active one. */
    public function discard(string $directory): void
    {
        if (!$this->isActive($directory)) {
            (new Filesystem())->remove($directory);
        }
    }

    /**
     * Marks the directory of a set the state file no longer names; running requests may still need it.
     * The directory of the calling kernel counts as retired too: after a switch it is the old one.
     */
    public function retire(string $directory): void
    {
        // An existing mark stays: the hour runs from the first one.
        if (!in_array($directory, $this->live(), true) && is_dir($directory) && !is_file($directory . '/' . self::MARK)) {
            touch($directory . '/' . self::MARK);
        }
    }

    /** Removes the directories retired more than an hour ago; an active one loses its mark. */
    public function prune(): void
    {
        $filesystem = new Filesystem();
        $active = $this->active();
        foreach (glob(dirname($this->kernel->getCacheDir()) . '/' . $this->kernel->getEnvironment() . '-*', GLOB_ONLYDIR) ?: [] as $directory) {
            $mark = $directory . '/' . self::MARK;
            if (!is_file($mark)) {
                continue;
            }
            if (in_array($directory, $active, true)) {
                $filesystem->remove($mark);
            } elseif (filemtime($mark) < time() - self::KEEP_SECONDS) {
                $filesystem->remove($directory);
            }
        }
    }

    /** @return list<string> */
    private function active(): array
    {
        return [$this->kernel->getCacheDir(), ...$this->live()];
    }

    /** @return list<string> the directories of the set in modules.json, which web requests use */
    private function live(): array
    {
        $state = $this->kernel->moduleStateFile()->read();
        $present = $state;
        $packages = $this->kernel->moduleSource()->packages($state);
        foreach ($state->modules as $entry) {
            // The kernel takes such a module as missing; its class is not asked for here, because loading it could end PHP.
            if ($entry->enabled && $entry->faulty === null && !$entry->missing && !$entry->livesIn($packages[$entry->package] ?? null)) {
                $present = $present->with($entry->asMissing(true));
            }
        }

        return [$this->kernel->cacheDirFor($state), $this->kernel->cacheDirFor($present)];
    }
}
