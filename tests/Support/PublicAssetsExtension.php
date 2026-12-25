<?php

namespace Vereinshafen\Core\Tests\Support;

use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use ReflectionClass;
use RuntimeException;

/**
 * Tests marked #[WritesPublicAssets] hold an exclusive file lock from before setUp() until after tearDown(), so that
 * public/assets is never written by two workers at once. The marker in the environment tells a nested PHPUnit
 * process of a test (it inherits the extension) that its parent holds the lock already.
 *
 * In a serial run a test without the attribute must leave public/ as it found it: a change there means the
 * attribute is missing. Under ParaTest another worker may change it meanwhile, so the check is left to the serial run.
 */
final class PublicAssetsExtension implements Extension
{
    private const MARKER = 'T1_PUBLIC_ASSETS_LOCKED';

    /** @var resource|null */
    private static $lock;
    private static ?string $publicChange = null;

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscriber(new class implements PreparationStartedSubscriber {
            public function notify(PreparationStarted $event): void
            {
                $test = $event->test();
                if ($test instanceof TestMethod) {
                    PublicAssetsExtension::before($test->className());
                }
            }
        });
        $facade->registerSubscriber(new class implements FinishedSubscriber {
            public function notify(Finished $event): void
            {
                PublicAssetsExtension::after($event->test()->name());
            }
        });
    }

    /** @param class-string $class */
    public static function before(string $class): void
    {
        $project = dirname(__DIR__, 2);
        if ((new ReflectionClass($class))->getAttributes(WritesPublicAssets::class) !== []) {
            if (getenv(self::MARKER) !== false) {
                return;
            }
            $lock = fopen($project . '/var/public-assets.lock', 'c');
            if ($lock === false || !flock($lock, LOCK_EX)) {
                throw new RuntimeException('The lock of public/assets cannot be taken.');
            }
            self::$lock = $lock;
            TestEnvironment::set(self::MARKER, '1');

            return;
        }
        self::$publicChange = TestWorker::number() === null ? self::change($project) : null;
    }

    public static function after(string $test): void
    {
        if (self::$lock !== null) {
            TestEnvironment::unset(self::MARKER);
            flock(self::$lock, LOCK_UN);
            fclose(self::$lock);
            self::$lock = null;

            return;
        }
        $before = self::$publicChange;
        self::$publicChange = null;
        if ($before !== null && $before !== self::change(dirname(__DIR__, 2))) {
            throw new RuntimeException($test . ' changed public/: its class needs #[WritesPublicAssets].');
        }
    }

    private static function change(string $project): string
    {
        clearstatcache(true, $project . '/public');
        $stat = stat($project . '/public');

        return $stat === false ? '' : $stat['ctime'] . '.' . $stat['mtime'];
    }
}
