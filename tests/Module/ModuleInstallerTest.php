<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\ModuleEntry;
use Vereinshafen\Core\Module\ModuleInstaller;
use Vereinshafen\Core\Module\ModuleInstallException;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Module\PackageEntry;
use Vereinshafen\Core\Tests\Support\FolderModuleSource;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** Composer is composer-stand-in.php in this folder; its project is a folder in the data directory of the test. */
final class ModuleInstallerTest extends ModuleTestCase
{
    private const string MODULES = __DIR__ . '/../Fixtures/modules';
    private const string NO_NETWORK = 'curl error 6 while downloading https://repo.packagist.org/packages.json: Could not resolve host';
    private const string CONFLICT = 'Your requirements could not be resolved to an installable set of packages.';

    protected function setUp(): void
    {
        parent::setUp();

        $filesystem = new Filesystem();
        $filesystem->copy(__DIR__ . '/composer-stand-in.php', self::dataDir() . '/composer');
        $filesystem->chmod(self::dataDir() . '/composer', 0o755);
        $filesystem->dumpFile(self::dataDir() . '/project/composer.json', '{"name": "fixture/project"}');
        self::setPackages();
    }

    /**
     * Package, constraint, whether the folder of alpha is the repository, failures of Composer, recorded constraint, message.
     *
     * @return iterable<string, array{string, string|null, bool, array<string, array{int, string}>, string|null, string|null}>
     */
    public static function installs(): iterable
    {
        yield 'from a folder' => ['fixture/alpha', '^1.0', true, [], '^1.0', null];
        yield 'from a folder without a constraint' => ['fixture/alpha', null, true, [], '@dev', null];
        yield 'from Packagist without a constraint' => ['acme/published', null, false, [], '^1.4', null];
        yield 'unknown package' => ['fixture/unknown', '^1.0', true, [], null, 'Could not find a matching version of package fixture/unknown'];
        yield 'no network' => ['fixture/alpha', '^1.0', true, ['fixture/alpha' => [100, self::NO_NETWORK]], null, self::NO_NETWORK];
    }

    /** @param array<string, array{int, string}> $failures */
    #[Test]
    #[DataProvider('installs')]
    public function MOD_01_InstallIsRecordedOnlyOnSuccess(string $package, ?string $constraint, bool $fromFolder, array $failures, ?string $recorded, ?string $message): void
    {
        self::composerAnswers($failures);
        $folder = $fromFolder ? (string) realpath(self::MODULES . '/alpha') : null;

        $failure = null;
        try {
            self::installer()->install($package, $constraint, $folder);
        } catch (ModuleInstallException $caught) {
            $failure = $caught;
        }

        if ($message !== null) {
            self::assertNotNull($failure, 'The failed install was not reported.');
            self::assertStringContainsString($message, $failure->getMessage());
            self::assertSame([], self::readState()->packages);
            self::assertSame(['name' => 'fixture/project'], self::json('project/composer.json'), 'The repository entry is still there.');

            return;
        }
        self::assertNull($failure, (string) $failure?->getMessage());
        self::assertNotNull($recorded);
        $repository = $folder === null ? null : ['type' => 'path', 'url' => $folder];
        self::assertEquals([$package => new PackageEntry($package, $recorded, $repository)], self::readState()->packages);
    }

    /**
     * Present modules; per start: failures of Composer, what it was asked for, the conditions afterwards.
     *
     * @return iterable<string, array{list<string>, list<array{array<string, array{int, string}>, list<string>, array<string, string>}>}>
     */
    public static function starts(): iterable
    {
        $offline = [100, self::NO_NETWORK];

        yield 'a present package is left alone' => [['alpha', 'foreign'], [
            [[], [], ['alpha' => 'on', 'foreign' => 'on']],
        ]];
        yield 'missing packages are installed' => [[], [
            [[], ['fixture/alpha:@dev', 'fixture/foreign:@dev'], ['alpha' => 'on', 'foreign' => 'on']],
        ]];
        yield 'a conflict marks the module faulty' => [['foreign'], [
            [['fixture/alpha' => [2, self::CONFLICT]], ['fixture/alpha:@dev'], ['alpha' => 'faulty: ' . self::CONFLICT, 'foreign' => 'on']],
        ]];
        yield 'a failed download is made up for at the next start' => [['foreign'], [
            [['fixture/alpha' => $offline], ['fixture/alpha:@dev'], ['alpha' => 'missing, switched on', 'foreign' => 'on']],
            [[], ['fixture/alpha:@dev'], ['alpha' => 'on', 'foreign' => 'on']],
        ]];
        yield 'an unreachable git repository counts as a failed download' => [['foreign'], [
            [['fixture/alpha' => [1, 'Failed to clone the repository']], ['fixture/alpha:@dev'], ['alpha' => 'missing, switched on', 'foreign' => 'on']],
        ]];
        yield 'a failure does not stop the next package' => [[], [
            [['fixture/alpha' => $offline], ['fixture/alpha:@dev', 'fixture/foreign:@dev'], ['alpha' => 'missing, switched on', 'foreign' => 'on']],
        ]];
    }

    /**
     * @param list<string>                                                                        $present
     * @param list<array{array<string, array{int, string}>, list<string>, array<string, string>}> $starts
     */
    #[Test]
    #[DataProvider('starts')]
    public function MOD_10_RecordedPackagesAreRestored(array $present, array $starts): void
    {
        self::setPackages(...$present);
        $state = new ModuleState();
        foreach (['alpha', 'foreign'] as $id) {
            $repository = ['type' => 'path', 'url' => (string) realpath(self::MODULES . '/' . $id)];
            $state = $state->with(self::entry($id))->withPackage(new PackageEntry('fixture/' . $id, '@dev', $repository));
        }
        self::writeState($state);

        foreach ($starts as $number => [$failures, $required, $conditions]) {
            self::composerAnswers($failures);
            self::installer()->restore();

            $start = sprintf('Start %d', $number + 1);
            self::assertSame($required, self::json('composer-required.json'), $start);
            self::assertSame($conditions, array_map(self::condition(...), self::readState()->modules), $start);
        }
    }

    private static function condition(ModuleEntry $entry): string
    {
        return match (true) {
            // Composer's message may be longer than the part the test knows.
            $entry->faulty !== null => 'faulty: ' . (str_contains($entry->faulty, self::CONFLICT) ? self::CONFLICT : $entry->faulty),
            default => ($entry->missing ? 'missing, ' : '') . match (true) {
                !$entry->enabled => 'switched off',
                $entry->missing => 'switched on',
                default => 'on',
            },
        };
    }

    /**
     * Sets how Composer ends from now on and forgets what it was asked for.
     *
     * @param array<string, array{int, string}> $failures by package name
     */
    private static function composerAnswers(array $failures): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile(self::dataDir() . '/composer-results.json', json_encode(['packagist' => ['acme/published'], 'failures' => $failures], JSON_THROW_ON_ERROR));
        $filesystem->dumpFile(self::dataDir() . '/composer-required.json', '[]');
    }

    private static function installer(): ModuleInstaller
    {
        $projectDir = self::dataDir() . '/project';

        return new ModuleInstaller(
            new FolderModuleSource($projectDir, self::dataDir()),
            new ModuleStateFile(self::dataDir() . '/modules.json'),
            $projectDir,
            self::dataDir() . '/composer',
            0
        );
    }

    /** @return array<mixed> */
    private static function json(string $file): array
    {
        /** @var array<mixed> $data */
        $data = json_decode((string) file_get_contents(self::dataDir() . '/' . $file), true, flags: JSON_THROW_ON_ERROR);

        return $data;
    }
}
