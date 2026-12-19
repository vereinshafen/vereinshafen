<?php

namespace Vereinshafen\Core\Tests\Support;

use RuntimeException;
use Symfony\Component\Finder\Finder;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleSourceInterface;

/**
 * Finds modules in folders. The file installed.json in the data directory
 * lists them, so the processes a test starts find the same ones; without it
 * all test modules and the modules of the repository are there.
 */
final class FolderModuleSource implements ModuleSourceInterface
{
    public const string LIST = 'installed.json';

    /** @var array<string, true> folders whose classes can be loaded */
    private static array $autoloaded = [];

    public function __construct(private readonly string $projectDir, private readonly string $dataDir)
    {
    }

    public function packages(): array
    {
        $packages = [];
        foreach ($this->folders() as $folder) {
            $module = self::read($folder);
            $packages[$module->package] = $module;
        }

        return $packages;
    }

    /** The module package in a folder; its classes can be loaded afterwards. */
    public static function read(string $folder): InstalledModule
    {
        $path = realpath($folder);
        $json = $path === false ? false : @file_get_contents($path . '/composer.json');
        if ($path === false || $json === false) {
            throw new RuntimeException(sprintf('There is no module package in "%s".', $folder));
        }
        /** @var array{name: string, version?: string, extra: array{vereinshafen: array{module: string}}, autoload: array{'psr-4': array<string, string>}} $composer */
        $composer = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::autoload($path, $composer['autoload']['psr-4']);

        $hash = hash_init('xxh128');
        foreach ((new Finder())->files()->in($path)->sortByName() as $file) {
            hash_update($hash, $file->getRelativePathname() . "\0" . $file->getContents() . "\0");
        }

        return new InstalledModule(
            $composer['name'],
            $path,
            $composer['extra']['vereinshafen']['module'],
            ($composer['version'] ?? '1.0.0') . '@' . hash_final($hash)
        );
    }

    /** @return list<string> */
    private function folders(): array
    {
        $list = $this->dataDir . '/' . self::LIST;
        if (is_file($list)) {
            /** @var list<string> $folders */
            $folders = json_decode((string) file_get_contents($list), true, flags: JSON_THROW_ON_ERROR);

            return $folders;
        }

        return [
            ...(glob($this->projectDir . '/tests/Fixtures/modules/*', GLOB_ONLYDIR) ?: []),
            ...(glob($this->projectDir . '/modules/*', GLOB_ONLYDIR) ?: []),
        ];
    }

    /** @param array<string, string> $namespaces */
    private static function autoload(string $path, array $namespaces): void
    {
        if (isset(self::$autoloaded[$path])) {
            return;
        }
        self::$autoloaded[$path] = true;
        spl_autoload_register(static function (string $class) use ($path, $namespaces): void {
            foreach ($namespaces as $prefix => $folder) {
                if (!str_starts_with($class, $prefix)) {
                    continue;
                }
                $file = $path . '/' . rtrim($folder, '/') . '/' . strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
            }
        });
    }
}
