<?php

namespace Vereinshafen\Core\Tests\Backup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Throwable;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\Backup\BackupReader;
use Vereinshafen\Core\Backup\BackupWriter;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\BackupFixture;

final class BackupRightsTest extends BackupFixture
{
    /** More calls than any step of the test needs; a step beyond it does not end. */
    private const int MAX_CALLS = 1000;

    /** A folder outside the data directory, which a fresh installation replaces. */
    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/vereinshafen-rights-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem())->remove($this->folder);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        yield 'backup' => ['backup'];
        yield 'restore' => ['restore'];
    }

    #[Test]
    #[DataProvider('cases')]
    public function SEC_23_Rights(string $case): void
    {
        if ($case === 'backup') {
            $this->backupNeedsTheRight();
        } else {
            $this->restoreIsTheSystems();
        }
    }

    /** A step of the backup is refused for an account without core.backup and served for one with it. */
    private function backupNeedsTheRight(): void
    {
        $backups = self::dataDir() . '/backups';
        (new Filesystem())->mkdir($backups);
        $archive = $backups . '/sicherung.tar.gz';
        $writer = self::service(BackupWriter::class)->forArchive($archive);
        $step = $writer->steps()[0];

        ActsAs::account(self::getContainer(), 'member:901');
        self::assertRefused(static fn(): mixed => $writer->work($step, null), 'A step of the backup was not refused for an account without the right.');
        clearstatcache();
        self::assertSame([], glob($backups . '/*') ?: [], 'The refused step wrote into the backups folder.');

        ActsAs::account(self::getContainer(), 'member:902', [CoreRights::BACKUP]);
        foreach ($writer->steps() as $each) {
            self::runStep(static fn(?array $data): ?array => $writer->work($each, $data), $each);
        }
        self::assertFileExists($archive, 'The backup of an account with the right was not written.');
    }

    /** A step of the restore is refused for the administrator and served for the system. */
    private function restoreIsTheSystems(): void
    {
        $archive = $this->folder . '/sicherung.tar.gz';
        ActsAs::bySystem(self::getContainer(), static function () use ($archive): void {
            $writer = self::service(BackupWriter::class)->forArchive($archive);
            foreach ($writer->steps() as $step) {
                self::runStep(static fn(?array $data): ?array => $writer->work($step, $data), $step);
            }
        });
        self::assertFileExists($archive);

        ActsAs::administrator(self::getContainer());
        $before = self::snapshot();
        $reader = self::service(BackupReader::class)->forArchive($archive);
        $step = $reader->steps()[0];
        self::assertRefused(static fn(): mixed => $reader->work($step, null), 'A step of the restore was not refused for the administrator.');
        self::assertSame($before, self::snapshot(), 'The refused step changed the database.');

        $this->freshInstallation();
        ActsAs::system(self::getContainer());
        $reader = self::service(BackupReader::class)->forArchive($archive);
        $step = $reader->steps()[0];
        self::runStep(static fn(?array $data): ?array => $reader->work($step, $data), $step);
    }

    /** @param callable(): mixed $call */
    private static function assertRefused(callable $call, string $message): void
    {
        try {
            $call();
        } catch (Throwable $thrown) {
            self::assertInstanceOf(AccessDeniedException::class, $thrown, $message . ' It ended with ' . $thrown::class . ': ' . $thrown->getMessage());

            return;
        }
        self::fail($message);
    }

    /**
     * Calls the step until it ends.
     *
     * @param callable(array<string, mixed>|null): (array<string, mixed>|null) $work
     */
    private static function runStep(callable $work, string $step): void
    {
        $data = null;
        for ($calls = 0; $calls < self::MAX_CALLS; ++$calls) {
            $data = $work($data);
            if ($data === null) {
                return;
            }
        }
        self::fail(sprintf('The step "%s" does not end.', $step));
    }
}
