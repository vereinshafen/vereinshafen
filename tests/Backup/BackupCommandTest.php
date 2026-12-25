<?php

namespace Vereinshafen\Core\Tests\Backup;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Backup\BackupManifest;
use Vereinshafen\Core\Tests\Support\BackupFixture;
use Vereinshafen\Core\Version;

final class BackupCommandTest extends BackupFixture
{
    /** Folders of the data directory a backup leaves out, each with a file in it here. */
    private const array LEFT_OUT = ['backups', 'restore', 'run', 'emergency'];

    #[Test]
    public function OPS_05_WritesOneArchive(): void
    {
        $files = self::fill();
        foreach (self::LEFT_OUT as $folder) {
            (new Filesystem())->dumpFile(self::dataDir() . '/' . $folder . '/liegt-hier.txt', 'nicht sichern');
        }
        self::connection()->insert('core__lock', ['key_id' => 'vereinshafen-test', 'key_token' => 'token', 'key_expiration' => time() + 600]);

        $output = sys_get_temp_dir() . '/vereinshafen-output-' . bin2hex(random_bytes(6)) . '.tar.gz';
        try {
            self::assertSame(Command::SUCCESS, self::create(['--output' => $output]));
            self::assertSame('manifest.json', BackupFixture::names($output)[0] ?? null);
        } finally {
            (new Filesystem())->remove($output);
        }

        self::assertSame(Command::SUCCESS, self::create([]));
        $archives = glob(self::dataDir() . '/backups/*') ?: [];
        $written = array_values(array_filter($archives, static fn(string $path): bool => basename($path) !== 'liegt-hier.txt'));
        self::assertCount(1, $written, 'Not exactly one archive in the backups folder: ' . implode(', ', $archives));
        self::assertMatchesRegularExpression('/^vereinshafen-backup-\d{8}-\d{6}\.tar\.gz$/', basename($written[0]));

        $names = BackupFixture::names($written[0]);
        self::assertSame('manifest.json', $names[0] ?? null, 'manifest.json is not the first entry.');
        $entries = BackupFixture::entries($written[0]);

        $manifest = json_decode((string) ($entries['manifest.json'] ?? ''), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertSame(BackupManifest::FORMAT, $manifest['format'] ?? null);
        self::assertSame(Version::CURRENT, $manifest['application'] ?? null);
        self::assertSame(self::platform(), $manifest['platform'] ?? null);
        $modules = $manifest['modules'] ?? null;
        self::assertIsArray($modules);
        foreach (self::modules() as $id) {
            self::assertSame(self::readState()->modules[$id]->installedVersion, $modules[$id] ?? null, sprintf('The manifest has not the version of module "%s".', $id));
        }
        $migrations = $manifest['migrations'] ?? null;
        self::assertIsArray($migrations);
        foreach (['core', ...self::modules()] as $owner) {
            $executed = self::connection()->fetchFirstColumn(sprintf('SELECT version FROM %s__migration_versions', $owner));
            self::assertNotSame([], $executed);
            self::assertEqualsCanonicalizing($executed, $migrations[$owner] ?? null, sprintf('The manifest has not the migrations of "%s".', $owner));
        }

        $tables = array_values(array_filter(
            self::tables(),
            static fn(string $table): bool => $table !== 'core__lock' && !str_ends_with($table, '__migration_versions')
        ));
        $tableEntries = array_values(array_filter(array_keys($entries), static fn(string $path): bool => str_starts_with($path, 'db/') && str_ends_with($path, '.jsonl')));
        self::assertEqualsCanonicalizing(array_map(static fn(string $table): string => 'db/' . $table . '.jsonl', $tables), $tableEntries);
        foreach ($tables as $table) {
            self::assertCount((int) self::connection()->fetchOne('SELECT COUNT(*) FROM ' . $table), BackupFixture::rows($entries, $table), sprintf('The rows of %s are not all in the archive.', $table));
        }

        $booking = self::connection()->fetchAssociative("SELECT id, created_at FROM finance__booking WHERE purpose = 'Hafengebühr und Fest'");
        self::assertIsArray($booking);
        $rows = array_values(array_filter(BackupFixture::rows($entries, 'finance__booking'), static fn(array $row): bool => (string) $row['id'] === (string) $booking['id']));
        self::assertCount(1, $rows);
        self::assertSame('2025-03-14', $rows[0]['booked_on'], 'A date is not written as Y-m-d.');
        self::assertSame('9000', $rows[0]['amount_cents'], 'A bigint is not written as a string.');
        self::assertFalse($rows[0]['no_receipt'], 'A boolean is not written as true or false.');
        self::assertSame(substr((string) $booking['created_at'], 0, 19), $rows[0]['created_at'], 'A timestamp is not written as stored, in UTC.');
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $rows[0]['created_at']);

        foreach ($files as $path => $content) {
            self::assertSame($content, $entries[$path] ?? null, sprintf('%s is not in the archive with its content.', $path));
        }
        foreach (array_keys($entries) as $path) {
            foreach (self::LEFT_OUT as $folder) {
                self::assertFalse($path === $folder || str_starts_with($path, $folder . '/'), sprintf('The archive holds %s.', $path));
            }
        }
    }

    /** @param array<string, string> $options */
    private static function create(array $options): int
    {
        return (new CommandTester((new Application(self::bootKernel()))->find('vereinshafen:backup:create')))->execute($options);
    }

    private static function platform(): string
    {
        $class = strtolower(self::connection()->getDatabasePlatform()::class);

        return str_contains($class, 'postgre') ? 'postgresql' : 'mariadb';
    }
}
