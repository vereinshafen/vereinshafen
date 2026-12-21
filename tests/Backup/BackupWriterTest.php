<?php

namespace Vereinshafen\Core\Tests\Backup;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Backup\BackupWriter;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Tests\Support\BackupFixture;

final class BackupWriterTest extends BackupFixture
{
    /** A stored file of several gzip members of 8 MiB, which the files step writes in more than one call. */
    private const int LARGE_BYTES = 24 * 1024 * 1024 + 1000;

    /** More calls than any run of the test needs; a run beyond it does not end. */
    private const int MAX_CALLS = 1000;

    #[Test]
    public function HOST_13_ContinuesAfterInterruption(): void
    {
        self::fill();
        $large = self::dataDir() . '/gross.bin';
        $handle = fopen($large, 'w');
        self::assertNotFalse($handle);
        for ($written = 0; $written < self::LARGE_BYTES; $written += 1024 * 1024) {
            fwrite($handle, random_bytes(min(1024 * 1024, self::LARGE_BYTES - $written)));
        }
        fclose($handle);
        self::service(FileStorage::class)->store('finance', $large);
        (new Filesystem())->remove($large);
        (new Filesystem())->mkdir(self::dataDir() . '/backups');

        $whole = self::dataDir() . '/backups/ohne-unterbrechung.tar.gz';
        $writer = self::service(BackupWriter::class)->forArchive($whole);
        foreach ($writer->steps() as $step) {
            self::finish($writer, $step, null);
        }

        $continued = self::dataDir() . '/backups/unterbrochen.tar.gz';
        $writer = self::service(BackupWriter::class)->forArchive($continued);
        foreach ($writer->steps() as $step) {
            if ($step !== 'files') {
                self::finish($writer, $step, null);
                continue;
            }
            $saved = $writer->work($step, null);
            self::assertNotNull($saved, 'The files step wrote everything in one call; there is nothing to interrupt.');
            clearstatcache();
            $savedLength = (int) filesize($continued . '.part');
            // The request after the saved state writes on and is killed before its state is saved.
            self::assertNotNull($writer->work($step, $saved), 'The files step ended in its second call; there is nothing to interrupt.');
            clearstatcache();
            self::assertGreaterThan($savedLength, (int) filesize($continued . '.part'), 'The archive is not longer than the saved length.');
            // The next request continues with the saved state.
            self::finish($writer, $step, $saved);
        }

        self::assertFileDoesNotExist($continued . '.part');
        self::assertSame(self::withoutCreated(BackupFixture::entries($whole)), self::withoutCreated(BackupFixture::entries($continued)));
    }

    /** @param array<string, mixed>|null $data */
    private static function finish(BackupWriter $writer, string $step, ?array $data): void
    {
        for ($calls = 0; $calls < self::MAX_CALLS; ++$calls) {
            $data = $writer->work($step, $data);
            if ($data === null) {
                return;
            }
        }
        self::fail(sprintf('The step "%s" does not end.', $step));
    }

    /**
     * The entries with the manifest's time of creation left out, which differs between two runs.
     *
     * @param array<string, string|null> $entries
     *
     * @return array<string, string|null>
     */
    private static function withoutCreated(array $entries): array
    {
        $manifest = json_decode((string) ($entries['manifest.json'] ?? ''), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        unset($manifest['created']);
        $entries['manifest.json'] = json_encode($manifest, JSON_THROW_ON_ERROR);

        return $entries;
    }
}
