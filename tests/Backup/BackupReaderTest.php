<?php

namespace Vereinshafen\Core\Tests\Backup;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;
use Vereinshafen\Core\Backup\BackupReader;
use Vereinshafen\Core\Backup\BackupWriter;
use Vereinshafen\Core\Backup\RestoreRefusedException;
use Vereinshafen\Core\Backup\UnsafeArchiveException;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Tests\Support\WritesPublicAssets;
use Vereinshafen\Core\Version;
use Vereinshafen\Finance\Category\CategoryKind;

#[WritesPublicAssets]
final class BackupReaderTest extends BackupFixture
{
    /** More calls than any restore of the test needs; a run beyond it does not end. */
    private const int MAX_CALLS = 1000;

    /** What one gzip member of the bomb inflates to: far beyond the 8 MiB a member of the writer holds. */
    private const int BOMB_BYTES = 96 * 1024 * 1024;

    /** A pax header beyond the 64 KiB a reader accepts. */
    private const int PAX_BYTES = 100 * 1024;

    /** What a refused oversized archive may add to the peak memory, well below the 128 MB of a shared host. */
    private const int MEMORY_BYTES = 64 * 1024 * 1024;

    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/vereinshafen-restore-' . bin2hex(random_bytes(6));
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

    #[Test]
    public function OPS_06_RestoresSameData(): void
    {
        $files = self::fill();
        $before = self::snapshot();
        $archive = $this->folder . '/sicherung.tar.gz';
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:create', ['--output' => $archive]));

        $this->freshInstallation();
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:restore', ['file' => $archive]));

        self::assertRestored($before, $files);
        self::assertArrayHasKey(self::COPIED_MODULE, self::readState()->modules, 'The copied module is not in the restored modules.json.');

        $highest = max([0, ...array_map(static fn(string $row): int => (int) json_decode($row, true, flags: JSON_THROW_ON_ERROR)['id'], $before['finance__category'])]);
        self::assertGreaterThan($highest, (int) self::storeCategory('Nach der Wiederherstellung', CategoryKind::Expense)->getId(), 'A new row does not get an id behind the restored ones.');
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeRestores(): iterable
    {
        yield 'an installation with an administrator' => ['administrator'];
        yield 'an archive of a newer application version' => ['newer'];
        yield 'a file that is not an archive of the writer' => ['foreign'];
        yield 'an entry with an absolute name' => ['absolute'];
        yield 'an entry with ..' => ['parent'];
        yield 'a symlink entry' => ['symlink'];
    }

    #[Test]
    #[DataProvider('unsafeRestores')]
    public function OPS_06_RefusesUnsafeRestore(string $case): void
    {
        $files = self::fill();
        $archive = $this->folder . '/sicherung.tar.gz';
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:create', ['--output' => $archive]));
        $manifest = (string) (BackupFixture::entries($archive)['manifest.json'] ?? '');
        self::assertNotSame('', $manifest, 'The archive has no manifest.');

        // A place outside the data directory an entry tries to write to.
        $outside = $this->folder . '/ausserhalb.txt';
        $relativeOutside = str_repeat('../', substr_count(self::dataDir() . '/files', '/')) . ltrim($outside, '/');
        $unsafe = $this->folder . '/unsicher.tar.gz';
        $path = match ($case) {
            'administrator' => $archive,
            'newer' => self::archive($unsafe, [['manifest.json', '0', self::newer($manifest)]]),
            'foreign' => self::archive($unsafe, [['liesmich.txt', '0', 'Keine Sicherung.'], ['manifest.json', '0', $manifest]]),
            'absolute' => self::archive($unsafe, [['manifest.json', '0', $manifest], [$outside, '0', 'von außen']]),
            'parent' => self::archive($unsafe, [['manifest.json', '0', $manifest], ['files/' . $relativeOutside, '0', 'von außen']]),
            'symlink' => self::archive($unsafe, [['manifest.json', '0', $manifest], ['files/verweis', '2', '', $this->folder]]),
            default => self::fail(sprintf('Unknown case %s.', $case)),
        };
        if ($case !== 'administrator') {
            self::removeAdministrator();
        }
        $before = self::snapshot();

        $reader = self::service(BackupReader::class)->forArchive($path);
        $refused = false;
        try {
            foreach ($reader->steps() as $step) {
                $data = null;
                for ($calls = 0;; ++$calls) {
                    self::assertLessThan(self::MAX_CALLS, $calls, sprintf('The step "%s" does not end.', $step));
                    $data = $reader->work($step, $data);
                    if ($data === null) {
                        break;
                    }
                }
            }
        } catch (RestoreRefusedException|UnsafeArchiveException) {
            $refused = true;
        }

        self::assertTrue($refused, 'The restore was not refused.');
        self::assertSame($before, self::snapshot(), 'The refused restore changed the database.');
        foreach ($files as $file => $content) {
            self::assertSame($content, @file_get_contents(self::dataDir() . '/' . $file), sprintf('The refused restore changed %s.', $file));
        }
        self::assertFileDoesNotExist($outside, 'An entry was written outside the data directory.');
        self::assertFalse(is_link(self::dataDir() . '/files/verweis'), 'A symlink entry was written.');
    }

    /** @return iterable<string, array{string}> */
    public static function oversizedParts(): iterable
    {
        yield 'a gzip member that inflates far beyond the member limit' => ['member'];
        yield 'a pax header beyond 64 KiB' => ['pax'];
    }

    #[Test]
    #[DataProvider('oversizedParts')]
    public function SEC_02_OversizedPartsAreRefused(string $case): void
    {
        $manifest = $this->manifest();
        $path = $this->folder . '/uebergross.tar.gz';
        $file = fopen($path, 'wb');
        self::assertNotFalse($file);
        fwrite($file, (string) gzencode(self::header('manifest.json', '0', strlen($manifest)) . self::padded($manifest)));
        if ($case === 'member') {
            // One member: a header and BOMB_BYTES of zeros, compressed in pieces so the test itself stays small.
            $deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 9]);
            self::assertNotFalse($deflate);
            fwrite($file, (string) deflate_add($deflate, self::header('files/gross.bin', '0', self::BOMB_BYTES), ZLIB_NO_FLUSH));
            $zeros = str_repeat("\0", 1024 * 1024);
            for ($written = 0; $written < self::BOMB_BYTES; $written += strlen($zeros)) {
                fwrite($file, (string) deflate_add($deflate, $zeros, ZLIB_NO_FLUSH));
            }
            fwrite($file, (string) deflate_add($deflate, '', ZLIB_FINISH));
        } else {
            $value = str_repeat('a', self::PAX_BYTES);
            $record = ' comment=' . $value . "\n";
            $length = strlen($record) + strlen((string) strlen($record));
            $length = strlen($record) + strlen((string) $length);
            $pax = $length . $record;
            fwrite($file, (string) gzencode(self::header('PaxHeader/notiz.txt', 'x', strlen($pax)) . self::padded($pax)));
            fwrite($file, (string) gzencode(self::header('files/notiz.txt', '0', 5) . self::padded('Notiz')));
        }
        fwrite($file, (string) gzencode(str_repeat("\0", 1024)));
        fclose($file);
        self::removeAdministrator();

        gc_collect_cycles();
        memory_reset_peak_usage();
        $base = memory_get_usage();
        $caught = null;
        try {
            $this->restore($path);
        } catch (Throwable $exception) {
            $caught = $exception;
        }
        $peak = memory_get_peak_usage() - $base;

        self::assertInstanceOf(UnsafeArchiveException::class, $caught, sprintf('The archive was not refused as unsafe: %s', $caught === null ? 'no exception' : $caught::class . ': ' . $caught->getMessage()));
        self::assertLessThan(self::MEMORY_BYTES, $peak, sprintf('Reading the archive took %d MB.', intdiv($peak, 1024 * 1024)));
    }

    /** @return iterable<string, array{string}> */
    public static function leftOutPlaces(): iterable
    {
        yield 'run/' => ['run/setup-restore.json'];
        yield 'emergency/' => ['emergency/reset'];
        yield 'installed.json' => ['installed.json'];
        yield './run/' => ['./run/setup-restore.json'];
        yield './installed.json' => ['./installed.json'];
    }

    #[Test]
    #[DataProvider('leftOutPlaces')]
    public function SEC_02_LeftOutPlacesAreRefused(string $name): void
    {
        // Format 1: the hand-built archives have no record of their entries.
        $manifest = str_replace('"format": 2', '"format": 1', $this->manifest());
        self::removeAdministrator();

        // The same archive with an ordinary file passes the check, so the place is what is refused.
        $ordinary = self::archive($this->folder . '/gewoehnlich.tar.gz', [['manifest.json', '0', $manifest], ['files/notiz.txt', '0', '{}']]);
        $reader = self::service(BackupReader::class)->forArchive($ordinary);
        self::assertContains('check', $reader->steps());
        $this->runStep($reader, 'check');

        $unsafe = self::archive($this->folder . '/unsicher.tar.gz', [['manifest.json', '0', $manifest], [$name, '0', '{}']]);
        $before = self::dataFiles();
        $reader = self::service(BackupReader::class)->forArchive($unsafe);
        $refusedIn = null;
        try {
            foreach ($reader->steps() as $step) {
                $refusedIn = $step;
                $this->runStep($reader, $step);
            }
            $refusedIn = null;
        } catch (RestoreRefusedException|UnsafeArchiveException) {
        }

        self::assertSame('check', $refusedIn, sprintf('The archive with %s was not refused in the check step.', $name));
        self::assertSame($before, self::dataFiles(), 'The refused restore changed the data directory.');
    }

    /** @return iterable<string, array{string}> */
    public static function cutsBetweenEntries(): iterable
    {
        yield 'cut at every gzip member boundary' => ['boundaries'];
        yield 'cut just before the record' => ['record'];
        yield 'a record whose number differs' => ['number'];
    }

    #[Test]
    #[DataProvider('cutsBetweenEntries')]
    public function OPS_11_CutBetweenEntriesRefused(string $case): void
    {
        self::fill();
        $archive = $this->backup();
        self::removeAdministrator();
        $stream = self::stream($archive);
        $record = self::entryNamed($stream, BackupWriter::RECORD);

        $cuts = [];
        if ($case === 'boundaries') {
            $whole = (string) file_get_contents($archive);
            $ends = self::memberEnds($archive);
            array_pop($ends);
            self::assertNotSame([], $ends, 'The archive is one gzip member; there is no boundary to cut at.');
            foreach ($ends as $end) {
                $cuts[sprintf('at byte %d', $end)] = substr($whole, 0, $end);
            }
        } elseif ($case === 'record') {
            $cuts['before the record'] = (string) gzencode(substr($stream, 0, $record['offset']));
        } else {
            $values = json_decode(substr($stream, $record['offset'] + $record['length'] - $record['size'] - self::paddingOf($record['size']), $record['size']), true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($values);
            self::assertIsInt($values['entries'] ?? null, 'The record holds no number.');
            $changed = json_encode(['entries' => $values['entries'] + 1], JSON_THROW_ON_ERROR);
            $cuts['with a number one too high'] = (string) gzencode(substr($stream, 0, $record['offset'])
                . self::header(BackupWriter::RECORD, '0', strlen($changed)) . self::padded($changed)
                . substr($stream, $record['offset'] + $record['length']));
        }

        $path = $this->folder . '/unvollstaendig.tar.gz';
        foreach ($cuts as $label => $content) {
            (new Filesystem())->dumpFile($path, $content);
            $this->assertRefusedAsIncomplete($path, $label);
        }
    }

    #[Test]
    public function OPS_11_CutInsideAnEntryRefused(): void
    {
        self::fill();
        $archive = $this->backup();
        self::removeAdministrator();
        $whole = (string) file_get_contents($archive);
        $starts = [0, ...self::memberEnds($archive)];
        $cut = intdiv(strlen($whole), 2);
        if (in_array($cut, $starts, true)) {
            ++$cut;
        }

        $path = $this->folder . '/abgeschnitten.tar.gz';
        (new Filesystem())->dumpFile($path, substr($whole, 0, $cut));
        $this->assertRefusedAsIncomplete($path, sprintf('cut at byte %d inside a gzip member', $cut));
    }

    #[Test]
    public function OPS_11_CompleteBackupRestores(): void
    {
        $files = self::fill();
        $before = self::snapshot();
        $archive = $this->backup();
        self::assertContains(BackupWriter::RECORD, BackupFixture::names($archive), 'The new backup holds no record.');

        $this->freshInstallation();
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:restore', ['file' => $archive]));

        self::assertRestored($before, $files);
        self::assertFileDoesNotExist(self::dataDir() . '/' . BackupWriter::RECORD, 'The record was left in the data folder.');
    }

    #[Test]
    public function OPS_11_OlderBackupRestores(): void
    {
        $files = self::fill();
        $before = self::snapshot();
        $stream = self::stream($this->backup());

        // Format 1: the manifest says so and the archive has no record.
        $manifest = self::entryNamed($stream, 'manifest.json');
        $values = json_decode(substr($stream, $manifest['offset'] + $manifest['length'] - $manifest['size'] - self::paddingOf($manifest['size']), $manifest['size']), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($values);
        $values['format'] = 1;
        $older = json_encode($values, JSON_THROW_ON_ERROR);
        $record = self::entryNamed($stream, BackupWriter::RECORD);
        self::assertLessThan($record['offset'], $manifest['offset']);
        $stream = substr($stream, 0, $manifest['offset'])
            . self::header('manifest.json', '0', strlen($older)) . self::padded($older)
            . substr($stream, $manifest['offset'] + $manifest['length'], $record['offset'] - $manifest['offset'] - $manifest['length'])
            . substr($stream, $record['offset'] + $record['length']);
        $archive = $this->folder . '/aelter.tar.gz';
        (new Filesystem())->dumpFile($archive, (string) gzencode($stream));
        self::assertNotContains(BackupWriter::RECORD, BackupFixture::names($archive));

        $this->freshInstallation();
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:restore', ['file' => $archive]));

        self::assertRestored($before, $files);
    }

    /** The manifest of a backup of this installation. */
    private function manifest(): string
    {
        $archive = $this->folder . '/sicherung.tar.gz';
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:create', ['--output' => $archive]));
        $manifest = (string) (BackupFixture::entries($archive)['manifest.json'] ?? '');
        self::assertNotSame('', $manifest, 'The archive has no manifest.');

        return $manifest;
    }

    /** Writes a backup of this installation with the command and returns its path. */
    private function backup(): string
    {
        $archive = $this->folder . '/sicherung.tar.gz';
        self::assertSame(Command::SUCCESS, self::command('vereinshafen:backup:create', ['--output' => $archive]));

        return $archive;
    }

    /**
     * Runs the restore of the archive and expects it refused in the check
     * step as incomplete, with the database and the data folder unchanged.
     */
    private function assertRefusedAsIncomplete(string $path, string $label): void
    {
        $before = self::snapshot();
        $files = self::dataFiles();
        $reader = self::service(BackupReader::class)->forArchive($path);
        $refusedIn = null;
        $caught = null;
        try {
            foreach ($reader->steps() as $step) {
                $refusedIn = $step;
                $this->runStep($reader, $step);
            }
            $refusedIn = null;
        } catch (RestoreRefusedException|UnsafeArchiveException $exception) {
            $caught = $exception;
        }

        self::assertNotNull($caught, sprintf('The archive %s was restored.', $label));
        self::assertSame('check', $refusedIn, sprintf('The archive %s was not refused in the check step.', $label));
        self::assertStringContainsString('incomplete', $caught->getMessage(), sprintf('The message for the archive %s does not say incomplete.', $label));
        self::assertSame($before, self::snapshot(), sprintf('The refused archive %s changed the database.', $label));
        self::assertSame($files, self::dataFiles(), sprintf('The refused archive %s changed the data folder.', $label));
    }

    /**
     * The installation holds the rows and files it held before the backup.
     *
     * @param array<string, list<string>> $before snapshot() before the backup
     * @param array<string, string>       $files  what fill() returned
     */
    private static function assertRestored(array $before, array $files): void
    {
        $after = self::snapshot();
        self::assertSame(array_keys($before), array_keys($after), 'The restored installation has other tables.');
        foreach ($before as $table => $rows) {
            if (str_ends_with($table, '__migration_versions')) {
                // The archive leaves them out (OPS-05): they say when the migrations ran, here and there; the same migrations ran.
                self::assertEqualsCanonicalizing(self::versions($rows), self::versions($after[$table]), sprintf('%s has other migrations.', $table));
                continue;
            }
            self::assertSame($rows, $after[$table], sprintf('The rows of %s are not those of the archive; the starter categories must appear once.', $table));
        }
        foreach ($files as $path => $content) {
            self::assertFileExists(self::dataDir() . '/' . $path);
            self::assertSame($content, file_get_contents(self::dataDir() . '/' . $path), sprintf('%s is not restored with its content.', $path));
        }
    }

    /** @return list<int> the byte offset in the file at which each gzip member ends, in order */
    private static function memberEnds(string $archive): array
    {
        $bytes = (string) file_get_contents($archive);
        $ends = [];
        $offset = 0;
        while ($offset < strlen($bytes)) {
            $context = inflate_init(ZLIB_ENCODING_GZIP);
            self::assertNotFalse($context);
            self::assertNotFalse(@inflate_add($context, substr($bytes, $offset), ZLIB_FINISH), sprintf('No gzip member starts at byte %d.', $offset));
            $read = inflate_get_read_len($context);
            self::assertGreaterThan(0, $read);
            $offset += $read;
            $ends[] = $offset;
        }

        return $ends;
    }

    /** The tar data of all gzip members of the archive, one after the other. */
    private static function stream(string $archive): string
    {
        $bytes = (string) file_get_contents($archive);
        $stream = '';
        $offset = 0;
        foreach (self::memberEnds($archive) as $end) {
            $stream .= (string) gzdecode(substr($bytes, $offset, $end - $offset));
            $offset = $end;
        }

        return $stream;
    }

    /**
     * The entry of the tar data with this name in its header, a pax header
     * before it included.
     *
     * @return array{offset: int, length: int, size: int} where it starts, its bytes with headers and padding, the bytes of its content
     */
    private static function entryNamed(string $stream, string $name): array
    {
        $start = null;
        for ($offset = 0; $offset + 512 <= strlen($stream);) {
            $header = substr($stream, $offset, 512);
            if ($header === str_repeat("\0", 512)) {
                break;
            }
            $size = (int) octdec(trim(substr($header, 124, 12), "\0 "));
            $start ??= $offset;
            $next = $offset + 512 + $size + self::paddingOf($size);
            if (in_array($header[156], ['x', 'g'], true)) {
                $offset = $next;
                continue;
            }
            if (rtrim(substr($header, 0, 100), "\0") === $name) {
                return ['offset' => $start, 'length' => $next - $start, 'size' => $size];
            }
            $start = null;
            $offset = $next;
        }
        self::fail(sprintf('The archive has no entry %s.', $name));
    }

    /** The bytes of zeros that fill content of this size up to whole blocks of 512 bytes. */
    private static function paddingOf(int $size): int
    {
        return (512 - $size % 512) % 512;
    }

    /** Runs every step of the restore of the archive. */
    private function restore(string $path): void
    {
        $reader = self::service(BackupReader::class)->forArchive($path);
        foreach ($reader->steps() as $step) {
            $this->runStep($reader, $step);
        }
    }

    /** Calls the step until it ends. */
    private function runStep(BackupReader $reader, string $step): void
    {
        $data = null;
        for ($calls = 0;; ++$calls) {
            self::assertLessThan(self::MAX_CALLS, $calls, sprintf('The step "%s" does not end.', $step));
            $data = $reader->work($step, $data);
            if ($data === null) {
                return;
            }
        }
    }

    /** @return array<string, string|null> the files of the data directory, path relative to it => content, null for a folder */
    private static function dataFiles(): array
    {
        $files = [];
        $root = self::dataDir();
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
            self::assertInstanceOf(SplFileInfo::class, $file);
            $files[substr($file->getPathname(), strlen($root) + 1)] = $file->isDir() ? null : (string) file_get_contents($file->getPathname());
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * @param list<string> $rows rows of a version table as snapshot() gives them
     *
     * @return list<string>
     */
    private static function versions(array $rows): array
    {
        return array_map(static fn(string $row): string => (string) json_decode($row, true, flags: JSON_THROW_ON_ERROR)['version'], $rows);
    }

    /** @param array<string, string> $input */
    private static function command(string $command, array $input): int
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find($command));

        return $tester->execute($input);
    }

    /** The manifest with an application version newer than the running one. */
    private static function newer(string $manifest): string
    {
        $values = json_decode($manifest, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($values);
        [$major] = explode('.', Version::CURRENT);
        $values['application'] = ((int) $major + 1) . '.0.0';

        return json_encode($values, JSON_THROW_ON_ERROR);
    }

    /**
     * Writes a gzip-compressed tar archive with these entries, made by hand
     * because the writer refuses to write unsafe ones.
     *
     * @param list<array{0: string, 1: string, 2: string, 3?: string}> $entries name, tar type flag, content, link target
     */
    private static function archive(string $path, array $entries): string
    {
        $tar = '';
        foreach ($entries as $entry) {
            [$name, $type, $content] = $entry;
            $tar .= self::header($name, $type, strlen($content), $entry[3] ?? '') . self::padded($content);
        }
        $tar .= str_repeat("\0", 1024);
        (new Filesystem())->dumpFile($path, (string) gzencode($tar));

        return $path;
    }

    /** The 512-byte tar header of an entry. */
    private static function header(string $name, string $type, int $size, string $link = ''): string
    {
        $header = str_pad($name, 100, "\0")
            . sprintf('%07o', 0o644) . "\0" . sprintf('%07o', 0) . "\0" . sprintf('%07o', 0) . "\0"
            . sprintf('%011o', $size) . "\0"
            . sprintf('%011o', time()) . "\0"
            . str_repeat(' ', 8)
            . $type
            . str_pad($link, 100, "\0")
            . "ustar\0" . '00';
        $header = str_pad($header, 512, "\0");
        $checksum = array_sum(array_map(ord(...), str_split($header)));

        return substr_replace($header, sprintf('%06o', $checksum) . "\0 ", 148, 8);
    }

    /** The content filled up to whole blocks of 512 bytes. */
    private static function padded(string $content): string
    {
        return $content . str_repeat("\0", (512 - strlen($content) % 512) % 512);
    }
}
