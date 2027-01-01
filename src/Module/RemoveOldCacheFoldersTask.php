<?php

namespace Vereinshafen\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Vereinshafen\Cron\Api\ScheduledTaskInterface;

/** Removes the cache folders of earlier states of the application and the modules (OPS-13). */
final readonly class RemoveOldCacheFoldersTask implements ScheduledTaskInterface
{
    public function __construct(
        #[Autowire('%kernel.cache_dir%')]
        private string $currentCacheFolder
    ) {
    }

    public function cronExpression(): string
    {
        return '0 3 * * *';
    }

    public function run(): void
    {
        $oldFolders = new Finder()
            ->directories()
            ->in(dirname($this->currentCacheFolder))
            ->depth(0)
            ->filter(fn ($folder) => $folder->getPathname() !== $this->currentCacheFolder);

        new Filesystem()->remove($oldFolders);
    }
}
