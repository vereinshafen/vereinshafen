<?php

namespace Vereinshafen\Core\Tests\Module;

use Closure;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Module\ModuleUpload;
use Vereinshafen\Core\Module\ModuleUploadRefusedException;
use Vereinshafen\Core\Module\ModuleUploadResult;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use ZipArchive;

/** A module arrives as a ZIP archive: it is checked outside the modules directory and only then put in place. */
#[SkipDatabaseRollback]
final class ModuleUploadTest extends ModuleTestCase
{
    /** Seconds a take-over may take in a process of its own. */
    private const float TAKE_OVER_SECONDS = 45.0;

    /** @return iterable<string, array{Closure(): string}> */
    public static function layouts(): iterable
    {
        yield 'in one top folder' => [static fn(): string => self::moduleZip(self::takeOutPackage(self::writePackage('gamma'), 'gamma-1.0.0'))];
        yield 'at the root' => [static fn(): string => self::moduleZip(self::takeOutPackage(self::writePackage('gamma')))];
        yield 'with macOS leftovers' => [static fn(): string => self::moduleZip(self::takeOutPackage(self::writePackage('gamma'), 'gamma') + [
            '__MACOSX/gamma/._composer.json' => 'resource fork',
            '.DS_Store' => 'finder',
            'gamma/.DS_Store' => 'finder',
        ])];
    }

    /** @param Closure(): string $archive */
    #[Test]
    #[DataProvider('layouts')]
    public function HOST_12_ArchiveLayoutsAreAccepted(Closure $archive): void
    {
        self::install(on: [], off: ['alpha']);

        $result = self::upload($archive());

        self::assertSame('gamma', $result->id);
        self::assertSame('1.0.0', $result->version);
        self::assertFalse($result->replaced);
        self::assertFileExists(self::dataDir() . '/modules/gamma/composer.json');
        self::assertDirectoryExists(self::dataDir() . '/modules/gamma/src');
        self::assertSame(['alpha', 'gamma'], self::folderNames(self::dataDir() . '/modules'));
        $modules = self::readState()->modules;
        self::assertArrayHasKey('gamma', $modules, 'The uploaded module is not registered.');
        self::assertFalse($modules['gamma']->enabled);
        self::assertNull($modules['gamma']->faulty);
        self::assertFalse($modules['alpha']->enabled);
    }

    #[Test]
    public function HOST_12_UploadReplacesTheFolder(): void
    {
        $old = self::writePackage('gamma', ['old.txt' => 'only in the old version']);
        $oldFolder = basename($old->path);
        self::writeState((new ModuleState())->with(self::entry($old, false)));
        $new = self::copyOutside($old);
        $filesystem = new Filesystem();
        $filesystem->remove($new->path . '/old.txt');
        $filesystem->dumpFile($new->path . '/new.txt', 'only in the new version');
        $entries = self::takeOutPackage($new, 'gamma-2');

        $result = self::upload(self::moduleZip($entries));

        self::assertSame('gamma', $result->id);
        self::assertTrue($result->replaced);
        self::assertSame(['gamma'], self::folderNames(self::dataDir() . '/modules'), sprintf('The old folder %s is still there.', $oldFolder));
        self::assertFileExists(self::dataDir() . '/modules/gamma/new.txt');
        self::assertFileDoesNotExist(self::dataDir() . '/modules/gamma/old.txt');
        self::assertSame(
            array_map(static fn(string $name): string => substr($name, strlen('gamma-2/')), array_keys($entries)),
            self::filesIn(self::dataDir() . '/modules/gamma'),
            'The folder does not hold exactly the files of the new version.'
        );
        self::assertFalse(self::readState()->modules['gamma']->enabled);
    }

    #[Test]
    public function HOST_12_RunningModuleIsTakenOver(): void
    {
        $admin = self::administrator();
        $gamma = self::moduleWithPage('gamma');
        $next = self::copyOutside($gamma);
        $next = self::newModuleVersion($next, '2.0.0', self::itemMigration($next, 'gamma'));
        // The kernel boots before gamma runs, so that this process never loads the classes of version 1.0.0
        // (writeState() would shut it down).
        $uploader = self::uploader();
        (new ModuleStateFile(self::dataDir() . '/modules.json'))->write((new ModuleState())->with(self::storedEntry($gamma, 'gamma')));

        $result = $uploader->upload(self::moduleZip(self::takeOutPackage($next, 'gamma-2.0.0')));

        self::assertSame('2.0.0', $result->version);
        self::assertTrue($result->replaced);
        $state = self::waitForState(
            static fn(ModuleState $state): bool => !is_file(self::takeOverQueue()) && $state->modules['gamma']->installedVersion === '2.0.0',
            'the uploaded version is taken over',
            self::TAKE_OVER_SECONDS
        );
        self::assertNull($state->modules['gamma']->faulty, 'The take-over failed.');
        self::assertTrue($state->modules['gamma']->enabled);
        $client = self::clientOf($admin);
        $client->request('GET', '/gamma');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('gamma 2.0.0', $client->getResponse()->getContent());
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['gamma__item']), 'The migration of the new version did not run.');
    }

    /** @return iterable<string, array{Closure(): string}> */
    public static function unusableArchives(): iterable
    {
        yield 'no ZIP' => [static function (): string {
            $path = self::outsideDir() . '/module.zip';
            file_put_contents($path, 'This is a text, not an archive.');

            return $path;
        }];
        yield 'two module folders' => [static fn(): string => self::moduleZip(
            self::takeOutPackage(self::writePackage('gamma'), 'gamma') + self::takeOutPackage(self::writePackage('delta'), 'delta')
        )];
        yield 'no composer.json' => [static fn(): string => self::moduleZip(array_diff_key(
            self::takeOutPackage(self::writePackage('gamma'), 'gamma'),
            ['gamma/composer.json' => true]
        ))];
        yield 'invalid composer.json' => [static fn(): string => self::moduleZip(
            ['gamma/composer.json' => '{"name": "fixture/gamma", "extra": '] + self::takeOutPackage(self::writePackage('gamma'), 'gamma')
        )];
        yield 'an entry path that leaves the folder' => [static fn(): string => self::moduleZip(
            self::takeOutPackage(self::writePackage('gamma'), 'gamma') + ['gamma/../../outside.txt' => 'escaped']
        )];
        yield 'the id of a core module' => [static fn(): string => self::moduleZip(self::takeOutPackage(self::writePackage('members'), 'members'))];
        yield 'the package of a core module' => [static function (): string {
            $entries = self::takeOutPackage(self::writePackage('gamma'), 'gamma');
            /** @var array<string, mixed> $composer */
            $composer = json_decode($entries['gamma/composer.json'], true, flags: JSON_THROW_ON_ERROR);
            $entries['gamma/composer.json'] = json_encode(['name' => 'vereinshafen/module-members'] + $composer, JSON_THROW_ON_ERROR);

            return self::moduleZip($entries);
        }];
        yield 'a module that does not fit this version' => [static fn(): string => self::moduleZip(
            self::takeOutPackage(self::writePackage('gamma', requiresCore: '0.0.*'), 'gamma')
        )];
        yield 'the id of another installed package' => [static fn(): string => self::moduleZip(self::takeOutPackage(self::writePackage('alpha'), 'alpha'))];
        yield 'more than 200 MB unpacked' => [static function (): string {
            $path = self::moduleZip(self::takeOutPackage(self::writePackage('gamma'), 'gamma'));
            // Zeros without disk space: a sparse file, packed small.
            $big = self::outsideDir() . '/big.bin';
            $handle = fopen($big, 'w');
            self::assertNotFalse($handle);
            self::assertTrue(ftruncate($handle, 200 * 1024 * 1024 + 1));
            fclose($handle);
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path));
            self::assertTrue($zip->addFile($big, 'gamma/big.bin'));
            self::assertTrue($zip->close());

            return $path;
        }];
        yield 'more than 20,000 entries' => [static function (): string {
            $entries = self::takeOutPackage(self::writePackage('gamma'), 'gamma');
            for ($i = count($entries); $i <= 20_000; ++$i) {
                $entries['gamma/many/' . $i . '.txt'] = '';
            }

            return self::moduleZip($entries);
        }];
    }

    /** @param Closure(): string $archive */
    #[Test]
    #[DataProvider('unusableArchives')]
    public function HOST_15_UnusableArchiveIsRefused(Closure $archive): void
    {
        self::install(on: [], off: ['alpha']);
        $path = $archive();
        // The folder for work files is there before, so that only what the upload leaves in it counts.
        (new Filesystem())->mkdir(self::dataDir() . '/run');
        $before = self::serverFiles();

        try {
            self::upload($path);
            self::fail('The archive was taken.');
        } catch (ModuleUploadRefusedException $refused) {
            self::assertStringStartsWith('module.upload.refused.', $refused->reason);
            $translator = self::getContainer()->get(TranslatorInterface::class);
            self::assertInstanceOf(TranslatorInterface::class, $translator);
            $message = $translator->trans($refused->reason, $refused->parameters, 'core', 'de');
            self::assertNotSame($refused->reason, $message, 'The reason has no German text.');
        }

        self::assertSame($before, self::serverFiles(), 'The upload changed the server.');
    }

    private static function upload(string $archive): ModuleUploadResult
    {
        return self::uploader()->upload($archive);
    }

    /** The upload service of a kernel booted with the modules as they are now. */
    private static function uploader(): ModuleUpload
    {
        self::ensureKernelShutdown();
        clearstatcache();
        self::bootKernel();
        $upload = self::getContainer()->get(ModuleUpload::class);
        self::assertInstanceOf(ModuleUpload::class, $upload);

        return $upload;
    }

    /**
     * The modules directory, modules.json and run/ of the data directory: path => content hash, link target or "folder".
     *
     * @return array<string, string>
     */
    private static function serverFiles(): array
    {
        clearstatcache();
        $files = [];
        foreach (['modules', 'modules.json', 'run'] as $name) {
            $path = self::dataDir() . '/' . $name;
            if (is_file($path)) {
                $files[$name] = (string) md5_file($path);
            } elseif (is_dir($path)) {
                $files[$name] = 'folder';
                $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                foreach ($items as $item) {
                    self::assertInstanceOf(SplFileInfo::class, $item);
                    $relative = substr($item->getPathname(), strlen(self::dataDir()) + 1);
                    $files[$relative] = match (true) {
                        $item->isLink() => 'link to ' . $item->getLinkTarget(),
                        $item->isDir() => 'folder',
                        default => (string) md5_file($item->getPathname()),
                    };
                }
            }
        }
        ksort($files);

        return $files;
    }

    /** @return list<string> the names in the folder, sorted */
    private static function folderNames(string $folder): array
    {
        clearstatcache();
        $names = array_values(array_diff(scandir($folder) ?: [], ['.', '..']));
        sort($names);

        return $names;
    }

    /** @return list<string> the files below the folder, relative to it, sorted */
    private static function filesIn(string $folder): array
    {
        clearstatcache();
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            self::assertInstanceOf(SplFileInfo::class, $file);
            $files[] = substr($file->getPathname(), strlen($folder) + 1);
        }
        sort($files);

        return $files;
    }

    private static function administrator(): Admin
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);
        self::ensureKernelShutdown();

        return $admin;
    }

    /** A new client, which sees the modules as they are now, logged in as the administrator. */
    private static function clientOf(Admin $admin): KernelBrowser
    {
        self::ensureKernelShutdown();
        clearstatcache();
        $client = self::createClient();
        $client->loginUser($admin, AdminFixture::FIREWALL);

        return $client;
    }
}
