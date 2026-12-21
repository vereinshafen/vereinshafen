<?php

namespace Vereinshafen\Core\Tests\Backup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Backup\BackupReader;
use Vereinshafen\Core\Backup\RestoreRefusedException;
use Vereinshafen\Core\Backup\UnsafeArchiveException;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Version;
use Vereinshafen\Finance\Category\CategoryKind;

final class BackupReaderTest extends BackupFixture
{
    /** More calls than any restore of the test needs; a run beyond it does not end. */
    private const int MAX_CALLS = 1000;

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
            $header = str_pad($name, 100, "\0")
                . sprintf('%07o', 0o644) . "\0" . sprintf('%07o', 0) . "\0" . sprintf('%07o', 0) . "\0"
                . sprintf('%011o', strlen($content)) . "\0"
                . sprintf('%011o', time()) . "\0"
                . str_repeat(' ', 8)
                . $type
                . str_pad($entry[3] ?? '', 100, "\0")
                . "ustar\0" . '00';
            $header = str_pad($header, 512, "\0");
            $checksum = array_sum(array_map(ord(...), str_split($header)));
            $header = substr_replace($header, sprintf('%06o', $checksum) . "\0 ", 148, 8);
            $tar .= $header . $content . str_repeat("\0", (512 - strlen($content) % 512) % 512);
        }
        $tar .= str_repeat("\0", 1024);
        (new Filesystem())->dumpFile($path, (string) gzencode($tar));

        return $path;
    }
}
