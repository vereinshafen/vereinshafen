<?php

namespace Vereinshafen\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Module\InstalledModule;
use Vereinshafen\Module\ModuleReader;
use Vereinshafen\Tests\ModulesDirectory;

final class ModuleReaderTest extends TestCase
{
    use ModulesDirectory;

    /**
     * Folders a module reader skips. Each case writes the folder "broken", whose id
     * stands in enabled.json where it has one.
     *
     * @return array<string, array{\Closure(string): void}>
     */
    public static function brokenFolders(): array
    {
        $usable = [
            'autoload' => ['psr-4' => ['Vereinshafen\\Broken\\' => 'src/']],
            'extra' => ['vereinshafen' => ['id' => 'broken', 'bundle' => 'Vereinshafen\\Broken\\BrokenModule']]
        ];
        $withoutId = $usable;
        unset($withoutId['extra']['vereinshafen']['id']);
        $withoutBundle = $usable;
        unset($withoutBundle['extra']['vereinshafen']['bundle']);
        $withoutPsr4 = $usable;
        unset($withoutPsr4['autoload']);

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
            'no id' => [static function (string $folder) use ($withoutId): void {
                self::writeComposerJson($folder, json_encode($withoutId, JSON_THROW_ON_ERROR));
            }],
            'no bundle' => [static function (string $folder) use ($withoutBundle): void {
                self::writeComposerJson($folder, json_encode($withoutBundle, JSON_THROW_ON_ERROR));
            }],
            'no autoload.psr-4' => [static function (string $folder) use ($withoutPsr4): void {
                self::writeComposerJson($folder, json_encode($withoutPsr4, JSON_THROW_ON_ERROR));
            }]
        ];
    }

    /**
     * @param \Closure(string): void $writeBrokenFolder
     */
    #[DataProvider('brokenFolders')]
    public function testMOD_27_SkipsBrokenFolders(\Closure $writeBrokenFolder): void
    {
        $writeBrokenFolder(self::modulesDirectory() . '/broken');
        self::copyModule('fixture-v1');
        self::enableModules('broken', 'fixture');

        $modules = new ModuleReader(self::modulesDirectory())->modules();

        $fixture = new InstalledModule(
            'fixture',
            self::modulesDirectory() . '/fixture',
            'Vereinshafen\\Fixture\\FixtureModule',
            ['Vereinshafen\\Fixture\\' => 'src/'],
            true
        );
        self::assertEquals([$fixture], $modules);
    }

    private static function writeComposerJson(string $folder, string $content): void
    {
        mkdir($folder);
        file_put_contents($folder . '/composer.json', $content);
    }
}
