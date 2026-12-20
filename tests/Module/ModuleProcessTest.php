<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\ModuleCheckFailedException;
use Vereinshafen\Core\Module\ModuleProcess;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestKernel;

final class ModuleProcessTest extends ModuleTestCase
{
    /** @return iterable<string, array{string, string|null}> */
    public static function modules(): iterable
    {
        yield 'healthy' => ['alpha', null];
        yield 'service with a missing reference' => ['broken_service', 'fixture.not_there'];
        yield 'template that cannot be compiled' => ['broken_template', 'fixture_filter_that_does_not_exist'];
        yield 'class PHP cannot compile' => ['broken_fatal', 'BrokenFatalBundle'];
    }

    /** @param string|null $cause what the message has to name; null: the check passes */
    #[Test]
    #[DataProvider('modules')]
    public function MOD_05_StartCheckFindsBrokenModules(string $id, ?string $cause): void
    {
        $candidate = self::install(on: [], off: [$id])->with(self::entry($id));
        $kernel = self::bootKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $process = self::getContainer()->get(ModuleProcess::class);
        self::assertInstanceOf(ModuleProcess::class, $process);

        $failure = null;
        try {
            $process->check($candidate);
        } catch (ModuleCheckFailedException $caught) {
            $failure = $caught;
        }

        $cacheDir = $kernel->cacheDirFor($candidate);
        if ($cause === null) {
            self::assertNull($failure, 'A healthy module failed the check: ' . $failure?->getMessage());
            self::assertDirectoryExists($cacheDir, 'The check did not build the cache.');

            return;
        }
        self::assertNotNull($failure, 'The check passed a broken module.');
        self::assertStringContainsString($cause, $failure->getMessage());
        self::assertStringNotContainsString('#0 ', $failure->getMessage(), 'The message holds a stack trace.');
        self::assertDirectoryDoesNotExist($cacheDir, 'The failed check left its cache behind.');
    }

    #[Test]
    public function MOD_05_CheckKeepsTheDirectoryOfTheLiveSet(): void
    {
        $live = self::install(on: ['broken_service']);
        $kernel = self::bootKernel(['withoutModules' => true]);
        self::assertInstanceOf(TestKernel::class, $kernel);
        $directory = $kernel->cacheDirFor($live);
        (new Filesystem())->dumpFile($directory . '/live', 'in use');
        $process = self::getContainer()->get(ModuleProcess::class);
        self::assertInstanceOf(ModuleProcess::class, $process);

        try {
            $process->check($live);
            self::fail('The check passed a broken module.');
        } catch (ModuleCheckFailedException) {
            self::assertFileExists($directory . '/live', 'The check deleted the directory of the live set.');
        }
    }
}
