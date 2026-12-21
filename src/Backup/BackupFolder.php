<?php

namespace Vereinshafen\Core\Backup;

use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Vereinshafen\Core\Kernel;

/** <data dir>/backups, where the archives of a backup run are written. */
#[Autoconfigure(public: true)]
final readonly class BackupFolder
{
    public function __construct(
        #[Autowire(service: 'kernel')]
        private Kernel $kernel,
    ) {
    }

    public function path(): string
    {
        return $this->kernel->dataDir() . '/backups';
    }

    /** The path of an archive made now: vereinshafen-backup-<Ymd-His>.tar.gz (UTC). */
    public function newArchive(): string
    {
        return $this->path() . '/vereinshafen-backup-' . (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd-His') . '.tar.gz';
    }

    /** @return list<string> the file names of the archives, the newest first */
    public function archives(): array
    {
        $names = [];
        foreach (glob($this->path() . '/vereinshafen-backup-*.tar.gz') ?: [] as $path) {
            $names[] = basename($path);
        }
        rsort($names);

        return $names;
    }
}
