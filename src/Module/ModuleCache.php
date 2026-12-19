<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Kernel;

/** The cache directories of module sets; the active one is never removed. */
final class ModuleCache
{
    private const string MARK = '.retired';
    private const int KEEP_SECONDS = 3600;

    public function __construct(#[Autowire(service: 'kernel')] private readonly Kernel $kernel)
    {
    }

    /** Removes a directory that was built for a trial, unless it is the active one. */
    public function discard(string $directory): void
    {
        if ($directory !== $this->kernel->getCacheDir()) {
            (new Filesystem())->remove($directory);
        }
    }

    /** Marks the directory of a set that is no longer active; running requests may still need it. */
    public function retire(string $directory): void
    {
        if ($directory !== $this->kernel->getCacheDir() && is_dir($directory)) {
            touch($directory . '/' . self::MARK);
        }
    }

    /** Removes the directories retired more than an hour ago. */
    public function prune(): void
    {
        $filesystem = new Filesystem();
        $active = $this->kernel->getCacheDir();
        foreach (glob(dirname($active) . '/' . $this->kernel->getEnvironment() . '-*', GLOB_ONLYDIR) ?: [] as $directory) {
            $mark = $directory . '/' . self::MARK;
            if ($directory !== $active && is_file($mark) && filemtime($mark) < time() - self::KEEP_SECONDS) {
                $filesystem->remove($directory);
            }
        }
    }
}
