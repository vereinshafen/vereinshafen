<?php

namespace Vereinshafen\Tests\Module;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Module\Model\InstalledModule;
use Vereinshafen\Module\ModuleReader;
use Vereinshafen\Tests\ModulesDirectory;

final class ModuleReaderTest extends TestCase
{
    use ModulesDirectory;

    /**
     * Folders the module reader leaves out. Each case writes the folder it is given; its id
     * is "broken", which stands in enabled.json, or "fixture" for the folder that
     * repeats the id of the module fixture and so has to sort after "fixture".
     *
     * @return array<string, array{Closure(string): void}>
     */
    public static function brokenFolders(): array
    {
        $usable = [
            'type' => 'vereinshafen-module',
            'autoload' => ['psr-4' => ['Vereinshafen\\Broken\\' => 'src/']],
            'extra' => ['vereinshafen' => [
                'id' => 'broken',
                'bundle' => 'Vereinshafen\\Broken\\BrokenModule',
                'require' => '^0.1'
            ]]
        ];
        $otherType = $usable;
        $otherType['type'] = 'library';
        $withoutId = $usable;
        unset($withoutId['extra']['vereinshafen']['id']);
        $withoutBundle = $usable;
        unset($withoutBundle['extra']['vereinshafen']['bundle']);
        $withoutPsr4 = $usable;
        unset($withoutPsr4['autoload']);
        $idOfFixture = $usable;
        $idOfFixture['extra']['vereinshafen']['id'] = 'fixture';

        return [
            'composer.json missing' => [static function (string $folder): void {
                mkdir($folder);
            }],
            'composer.json unreadable' => [static function (string $folder) use ($usable): void {
                self::writeComposerJson($folder, json_encode($usable, JSON_THROW_ON_ERROR));
                chmod($folder . '/composer.json', 0o000);
            }],
            'no valid JSON' => [static function (string $folder): void {
                self::writeComposerJson($folder, '{"extra": {"vereinshafen": {"id": "broken"');
            }],
            'type not vereinshafen-module' => [static function (string $folder) use ($otherType): void {
                self::writeComposerJson($folder, json_encode($otherType, JSON_THROW_ON_ERROR));
            }],
            'no id' => [static function (string $folder) use ($withoutId): void {
                self::writeComposerJson($folder, json_encode($withoutId, JSON_THROW_ON_ERROR));
            }],
            'no bundle' => [static function (string $folder) use ($withoutBundle): void {
                self::writeComposerJson($folder, json_encode($withoutBundle, JSON_THROW_ON_ERROR));
            }],
            'no autoload.psr-4' => [static function (string $folder) use ($withoutPsr4): void {
                self::writeComposerJson($folder, json_encode($withoutPsr4, JSON_THROW_ON_ERROR));
            }],
            'id already used' => [static function (string $folder) use ($idOfFixture): void {
                self::writeComposerJson($folder, json_encode($idOfFixture, JSON_THROW_ON_ERROR));
            }]
        ];
    }

    /**
     * Changes the composer.json of the module in the folder "fixture" of the modules folder.
     *
     * @param Closure(array<string, mixed>): array<string, mixed> $change
     */
    public static function changeFixtureComposerJson(Closure $change): void
    {
        $path = self::modulesDirectory() . '/fixture/composer.json';
        $composerJson = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        file_put_contents($path, json_encode($change($composerJson), JSON_THROW_ON_ERROR));
    }

    /**
     * @param Closure(string): void $writeBrokenFolder
     */
    #[DataProvider('brokenFolders')]
    public function testMOD_27_LeavesOutBrokenFolders(Closure $writeBrokenFolder): void
    {
        $writeBrokenFolder(self::modulesDirectory() . '/left-out');
        self::copyModule('fixture-v1');
        self::enableModules('broken', 'fixture');

        $modules = new ModuleReader(self::modulesDirectory())->modules();

        $fixture = new InstalledModule(
            'fixture',
            self::modulesDirectory() . '/fixture',
            'Vereinshafen\\Fixture\\FixtureModule',
            ['Vereinshafen\\Fixture\\' => 'src/'],
            true,
            '1.0.0',
            null,
            null
        );
        self::assertEquals([$fixture], $modules);
    }

    /**
     * @return iterable<string, array{?string, bool, array<string, string>, ?string}>
     */
    public static function versionConstraints(): iterable
    {
        yield '^0.1' => ['^0.1', true, [], null];
        yield 'no extra.vereinshafen.require' => [null, false, [], null];
        yield 'only under require' => [null, false, ['vereinshafen/vereinshafen' => '^0.1'], 'module.unfit.no_version'];
        yield '^0.2' => ['^0.2', false, [], null];
        yield '^1.0' => ['^1.0', false, [], null];
        yield 'no constraint' => ['not a version', false, [], null];
    }

    /**
     * @param array<string, string> $require
     * @param ?string               $reason  the key of the reason it does not fit, null where any reason will do
     */
    #[DataProvider('versionConstraints')]
    public function testMOD_05_VersionsAModuleFits(
        ?string $constraint,
        bool $fits,
        array $require,
        ?string $reason
    ): void {
        self::copyModule('fixture-v1');
        self::changeFixtureComposerJson(static function (array $composerJson) use ($constraint, $require): array {
            unset($composerJson['require'], $composerJson['extra']['vereinshafen']['require']);
            if ($require !== []) {
                $composerJson['require'] = $require;
            }
            if ($constraint !== null) {
                $composerJson['extra']['vereinshafen']['require'] = $constraint;
            }

            return $composerJson;
        });

        $modules = new ModuleReader(self::modulesDirectory())->modules();

        self::assertCount(1, $modules);
        self::assertSame('fixture', $modules[0]->id);
        if ($fits) {
            self::assertNull($modules[0]->unfit);

            return;
        }
        self::assertInstanceOf(TranslatableMessage::class, $modules[0]->unfit);
        if ($reason !== null) {
            self::assertSame($reason, $modules[0]->unfit->getMessage());
        }
    }

    /**
     * @return iterable<string, array{?array<string, string>, bool, bool}>
     */
    public static function packagesAndVendor(): iterable
    {
        yield 'package without vendor' => [null, false, false];
        yield 'package with vendor' => [null, true, true];
        yield 'only php and ext-* without vendor' => [['php' => '>=8.4', 'ext-intl' => '*'], false, true];
    }

    /**
     * @param ?array<string, string> $require null keeps the package acme/greeting of the fixture
     */
    #[DataProvider('packagesAndVendor')]
    public function testMOD_37_PackagesNeedVendor(?array $require, bool $withVendor, bool $fits): void
    {
        self::copyModule('packages');
        if ($require !== null) {
            self::changeFixtureComposerJson(static function (array $composerJson) use ($require): array {
                $composerJson['require'] = $require;

                return $composerJson;
            });
        }
        if (!$withVendor) {
            new Filesystem()->remove(self::modulesDirectory() . '/fixture/vendor');
        }

        $modules = new ModuleReader(self::modulesDirectory())->modules();

        self::assertCount(1, $modules);
        self::assertSame('packages', $modules[0]->id);
        if ($fits) {
            self::assertNull($modules[0]->unfit);

            return;
        }
        self::assertSame('module.unfit.no_packages', $modules[0]->unfit?->getMessage());
    }

    private static function writeComposerJson(string $folder, string $content): void
    {
        mkdir($folder);
        file_put_contents($folder . '/composer.json', $content);
    }
}
