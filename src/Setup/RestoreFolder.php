<?php

namespace Vereinshafen\Core\Setup;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Vereinshafen\Core\Kernel;

/** <data dir>/restore, where the archives for the restore in the setup are put by file access or upload. */
#[Autoconfigure(public: true)]
final readonly class RestoreFolder
{
    public function __construct(
        #[Autowire(service: 'kernel')]
        private Kernel $kernel,
    ) {
    }

    public function path(): string
    {
        return $this->kernel->dataDir() . '/restore';
    }

    /** The file that holds the path of the archive of the run in progress. */
    public function marker(): string
    {
        return $this->kernel->dataDir() . '/run/restore-archive.txt';
    }

    /** A run in progress that was left is not continued once an administrator was set up. */
    public function abandon(): void
    {
        @unlink($this->marker());
    }

    /** @return list<string> the file names of the archives */
    public function archives(): array
    {
        $names = [];
        foreach (glob($this->path() . '/*.tar.gz') ?: [] as $path) {
            if (is_file($path)) {
                $names[] = basename($path);
            }
        }
        sort($names);

        return $names;
    }
}
