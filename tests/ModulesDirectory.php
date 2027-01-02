<?php

namespace Vereinshafen\Tests;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Before;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;
use Vereinshafen\Kernel;

/**
 * For KernelTestCase and WebTestCase: the Kernel runs on one modules folder for all
 * test classes (the class of a module is loaded from the folder where it was first seen), which is empty at the
 * start of every test.
 */
trait ModulesDirectory
{
    private static int $lastModuleTime = 0;

    /**
     * @param array{environment?: string, debug?: bool} $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel($options['environment'] ?? 'test', $options['debug'] ?? true, self::modulesDirectory());
    }

    protected static function modulesDirectory(): string
    {
        return sys_get_temp_dir() . '/vereinshafen-modules';
    }

    #[Before]
    protected function emptyModulesDirectory(): void
    {
        $filesystem = new Filesystem();
        $filesystem->remove(self::modulesDirectory());
        $filesystem->mkdir(self::modulesDirectory());
        // The transaction of each test is rolled back, the migrations it ran included: no marker may outlive it.
        $filesystem->remove(glob(dirname(__DIR__) . '/var/cache/test/*/migrations-done') ?: []);
    }

    /**
     * Copies a module of tests/Module/fixtures (fixture-v1, fixture-v2, priority, places, packages) into
     * the folder $folder of the modules folder, over what lies there. Its
     * files get a modification time later than the copy before.
     */
    protected static function copyModule(string $fixture, string $folder = 'fixture'): void
    {
        $target = self::modulesDirectory() . '/' . $folder;
        $filesystem = new Filesystem();
        $filesystem->mirror(__DIR__ . '/Module/fixtures/' . $fixture, $target, null, ['override' => true]);

        self::$lastModuleTime = max(time(), self::$lastModuleTime + 1);
        $directory = new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($directory);
        foreach ($files as $file) {
            $filesystem->touch((string) $file, self::$lastModuleTime);
        }
    }

    /**
     * Writes enabled.json: these modules are enabled, all others disabled.
     */
    protected static function enableModules(string ...$ids): void
    {
        $enabledJson = json_encode(array_values($ids), JSON_THROW_ON_ERROR);
        file_put_contents(self::modulesDirectory() . '/enabled.json', $enabledJson);
    }
}
