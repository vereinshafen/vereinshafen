<?php

namespace Vereinshafen\Tests\Module;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Module\RemoveOldCacheFoldersTask;

final class RemoveOldCacheFoldersTaskTest extends TestCase
{
    public function testOPS_13_OnlyCurrentCacheFolderStays(): void
    {
        $environmentFolder = sys_get_temp_dir() . '/vereinshafen-cache-folders/prod';
        $filesystem = new Filesystem();
        $filesystem->remove(dirname($environmentFolder));
        $filesystem->dumpFile($environmentFolder . '/current/marker', 'current');
        $filesystem->dumpFile($environmentFolder . '/old-one/twig/page.php', 'old');
        $filesystem->dumpFile($environmentFolder . '/old-two/marker', 'old');

        new RemoveOldCacheFoldersTask($environmentFolder . '/current')->run();

        self::assertSame(['current'], array_values(array_diff(scandir($environmentFolder), ['.', '..'])));
        self::assertFileExists($environmentFolder . '/current/marker');
    }
}
