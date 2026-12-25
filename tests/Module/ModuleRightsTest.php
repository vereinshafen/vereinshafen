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
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleUpload;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

#[SkipDatabaseRollback]
final class ModuleRightsTest extends ModuleTestCase
{
    /**
     * Each case prepares the modules and returns the action, on a service of the booted kernel, and the check that
     * it took place.
     *
     * @return iterable<string, array{Closure(): array{Closure(): mixed, Closure(): void}}>
     */
    public static function actions(): iterable
    {
        yield 'enable' => [static function (): array {
            self::install(on: [], off: ['alpha']);
            $manager = self::manager();

            return [
                static fn(): mixed => $manager->enable('alpha'),
                static fn() => self::assertTrue(self::readState()->modules['alpha']->enabled, 'The module was not switched on.'),
            ];
        }];
        yield 'disable' => [static function (): array {
            self::install(on: ['alpha']);
            $manager = self::manager();

            return [
                static fn(): mixed => $manager->disable('alpha'),
                static fn() => self::assertFalse(self::readState()->modules['alpha']->enabled, 'The module was not switched off.'),
            ];
        }];
        yield 'uninstall' => [static function (): array {
            $gamma = self::writePackage('gamma');
            self::writeState((new ModuleState())->with(self::entry($gamma, false)));
            $manager = self::manager();

            return [
                static function () use ($manager): void {
                    $manager->uninstall('gamma');
                },
                static function () use ($gamma): void {
                    self::assertArrayNotHasKey('gamma', self::readState()->modules, 'The module is still registered.');
                    self::assertDirectoryDoesNotExist($gamma->path);
                },
            ];
        }];
        yield 'upload' => [static function (): array {
            self::install(on: [], off: ['alpha']);
            $archive = self::moduleZip(self::takeOutPackage(self::writePackage('gamma'), 'gamma-1.0.0'));
            self::ensureKernelShutdown();
            clearstatcache();
            self::bootKernel();
            $upload = self::getContainer()->get(ModuleUpload::class);
            self::assertInstanceOf(ModuleUpload::class, $upload);

            return [
                static fn(): mixed => $upload->upload($archive),
                static function (): void {
                    self::assertArrayHasKey('gamma', self::readState()->modules, 'The uploaded module is not registered.');
                    self::assertFileExists(self::dataDir() . '/modules/gamma/composer.json');
                },
            ];
        }];
    }

    /** @param Closure(): array{Closure(): mixed, Closure(): void} $case */
    #[Test]
    #[DataProvider('actions')]
    public function SEC_23_Rights(Closure $case): void
    {
        [$action, $assertServed] = $case();
        $before = self::moduleFiles();

        ActsAs::account(self::getContainer(), 'member:901');
        try {
            $action();
            self::fail('An account without the right to manage modules was not refused.');
        } catch (AccessDeniedException) {
        }
        clearstatcache();
        self::assertSame($before, self::moduleFiles(), 'The refused action changed the modules.');

        ActsAs::account(self::getContainer(), 'member:902', [CoreRights::MODULES_MANAGE]);
        $action();
        clearstatcache();
        $assertServed();
    }

    /** The manager of an application started with the current modules.json. */
    private static function manager(): ModuleManager
    {
        self::ensureKernelShutdown();
        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);

        return $manager;
    }

    /**
     * modules.json and the entries of modules/ and delivered/, a linked folder not followed: path => content hash,
     * link target or "folder".
     *
     * @return array<string, string>
     */
    private static function moduleFiles(): array
    {
        $files = ['modules.json' => (string) hash_file('sha256', self::dataDir() . '/modules.json')];
        foreach (['modules', 'delivered'] as $folder) {
            $path = self::dataDir() . '/' . $folder;
            if (!is_dir($path)) {
                continue;
            }
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
            foreach ($entries as $entry) {
                self::assertInstanceOf(SplFileInfo::class, $entry);
                $name = substr($entry->getPathname(), strlen(self::dataDir()) + 1);
                $files[$name] = match (true) {
                    $entry->isLink() => 'link ' . $entry->getLinkTarget(),
                    $entry->isDir() => 'folder',
                    default => (string) hash_file('sha256', $entry->getPathname()),
                };
            }
        }
        ksort($files);

        return $files;
    }
}
