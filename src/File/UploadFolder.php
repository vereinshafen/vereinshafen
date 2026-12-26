<?php

namespace Vereinshafen\Core\File;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Vereinshafen\Core\Kernel;

/**
 * Gives an upload a path whose base name is its original name, for a service that takes paths:
 * <data dir>/upload/<random hex>/<name>. Only this folder is ever removed.
 */
#[Autoconfigure(public: true)]
final readonly class UploadFolder
{
    private const int MAX_AGE_SECONDS = 86400;
    private const int NAME_BYTES = 255;

    public function __construct(#[Autowire(service: 'kernel')] private Kernel $kernel)
    {
    }

    /** Moves the upload into a folder of its own below the data directory, named as the browser sent it. */
    public function place(UploadedFile $upload): string
    {
        $this->removeOld();
        $directory = $this->base() . '/' . bin2hex(random_bytes(16));
        (new Filesystem())->mkdir($directory);
        $name = self::cleanName($upload->getClientOriginalName());
        $upload->move($directory, $name);

        return $directory . '/' . $name;
    }

    /** Removes the folder of a path place() returned. */
    public function remove(string $path): void
    {
        $directory = dirname($path);
        if (dirname($directory) === $this->base() && preg_match('/^[0-9a-f]{32}$/', basename($directory)) === 1) {
            (new Filesystem())->remove($directory);
        }
    }

    private function removeOld(): void
    {
        foreach (glob($this->base() . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $time = @filemtime($directory);
            if ($time !== false && $time < time() - self::MAX_AGE_SECONDS) {
                (new Filesystem())->remove($directory);
            }
        }
    }

    private function base(): string
    {
        return $this->kernel->dataDir() . '/upload';
    }

    /** The base name after / and \, valid UTF-8, without control characters; `upload` when empty or only dots. */
    private static function cleanName(string $name): string
    {
        $parts = preg_split('~[/\\\\]~', mb_scrub($name, 'UTF-8'));
        $name = is_array($parts) ? (string) end($parts) : $name;
        $name = trim((string) preg_replace('/[\x00-\x1f\x7f]/', '', $name));
        $name = mb_strcut($name, 0, self::NAME_BYTES, 'UTF-8');

        return trim($name, '.') === '' ? 'upload' : $name;
    }
}
