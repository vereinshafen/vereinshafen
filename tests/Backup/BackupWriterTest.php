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
        self::storeLarge();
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

    #[Test]
    public function OPS_11_RecordsItsEntries(): void
    {
        self::fill();
        self::storeLarge();
        (new Filesystem())->mkdir(self::dataDir() . '/backups');

        $archive = self::dataDir() . '/backups/sicherung.tar.gz';
        $writer = self::service(BackupWriter::class)->forArchive($archive);
        foreach ($writer->steps() as $step) {
            self::finish($writer, $step, null);
        }
        self::assertGreaterThan(1, count(BackupFixture::memberSizes($archive)), 'The archive is one gzip member; the large file is not written across several.');

        // tar lists every file and folder entry once, a file across several gzip members included, and no pax header.
        $names = BackupFixture::names($archive);
        self::assertSame(BackupWriter::RECORD, end($names), 'The record is not the last entry of the archive.');
        $record = BackupFixture::entries($archive)[BackupWriter::RECORD] ?? null;
        self::assertNotNull($record, 'The record is not a file in the archive.');
        $values = json_decode($record, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($values);
        self::assertSame(count($names) - 1, $values['entries'] ?? null, 'The record does not hold the number of entries before it.');
    }

    /** Stores a file of several gzip members of 8 MiB, which the files step writes in more than one call. */
    private static function storeLarge(): void
    {
        $large = self::dataDir() . '/gross.bin';
        $handle = fopen($large, 'w');
        self::assertNotFalse($handle);
        for ($written = 0; $written < self::LARGE_BYTES; $written += 1024 * 1024) {
            fwrite($handle, random_bytes(min(1024 * 1024, self::LARGE_BYTES - $written)));
        }
        fclose($handle);
        self::service(FileStorage::class)->store('finance', $large);
        (new Filesystem())->remove($large);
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
