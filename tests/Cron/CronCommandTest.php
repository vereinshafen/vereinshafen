<?php

namespace Vereinshafen\Tests\Cron;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Vereinshafen\Tests\ModulesDirectory;

/**
 * The tasks of the fixture module (tests/Module/fixtures/fixture-v1/src/Task)
 * note each run in a file of the task folder. All of them run at 3 o'clock.
 */
#[SkipDatabaseRollback]
final class CronCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ModulesDirectory;

    // Removes the runs earlier tests recorded and the files of the fixture's tasks.
    protected function setUp(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if ($connection->createSchemaManager()->tablesExist(['scheduled_task'])) {
            $connection->createQueryBuilder()->delete('scheduled_task')->executeStatement();
        }
        $filesystem = new Filesystem();
        $filesystem->remove(self::taskFolder());
        $filesystem->mkdir(self::taskFolder());
    }

    public function testOPS_03_DueTasksRun(): void
    {
        self::mockTime(self::berlin('2026-06-01 10:00'));
        self::runCron();
        self::assertSame(1, self::runs('NotingTask'), 'A task that never ran runs at once.');

        self::mockTime(self::berlin('2026-06-02 02:59'));
        self::runCron();
        self::assertSame(1, self::runs('NotingTask'), 'A task whose next time has not come does not run.');

        self::mockTime(self::berlin('2026-06-02 03:00'));
        self::runCron();
        self::assertSame(2, self::runs('NotingTask'), 'A task whose time was reached runs.');
    }

    public function testOPS_03_MissedTimesMadeUpOnce(): void
    {
        self::mockTime(self::berlin('2026-06-01 10:00'));
        self::runCron();
        self::ensureKernelShutdown();

        self::mockTime(self::berlin('2026-06-04 10:00'));
        self::bootKernel();
        self::runCron();
        self::assertSame(2, self::runs('NotingTask'), 'The missed times are not made up for once.');

        self::mockTime(self::berlin('2026-06-04 10:05'));
        self::runCron();
        self::mockTime(self::berlin('2026-06-05 02:59'));
        self::runCron();
        self::assertSame(2, self::runs('NotingTask'), 'The task does not run again before its next time.');

        self::mockTime(self::berlin('2026-06-05 03:00'));
        self::runCron();
        self::assertSame(3, self::runs('NotingTask'), 'The task runs at its next time.');
    }

    public function testOPS_03_FailedTaskWaitsForNextTime(): void
    {
        touch(self::taskFolder() . '/fail');
        $process = self::startCron();
        $process->wait();

        self::assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('The fixture task failed on purpose.', $process->getErrorOutput());
        self::assertSame(1, self::runs('FailingTask'));
        self::assertSame(1, self::runs('NotingTask'), 'The other tasks of the run still run.');
        self::assertSame(1, self::runs('WaitingTask'), 'The other tasks of the run still run.');

        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
        self::mockTime($now->modify('+1 minute'));
        self::runCron();
        self::assertSame(1, self::runs('FailingTask'), 'A failed task does not run again before its next time.');

        unlink(self::taskFolder() . '/fail');
        self::mockTime($now->modify('+1 day')->setTime(3, 0));
        self::runCron();
        self::assertSame(2, self::runs('FailingTask'), 'A failed task runs at its next time.');
    }

    public function testOPS_03_InvalidCronExpression(): void
    {
        touch(self::taskFolder() . '/invalid');
        $process = self::startCron();
        $process->wait();

        self::assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('FailingTask failed: every morning', $process->getErrorOutput());
        self::assertSame(0, self::runs('FailingTask'));
        self::assertSame(1, self::runs('NotingTask'), 'The other tasks of the run still run.');
        self::assertSame(1, self::runs('WaitingTask'), 'The other tasks of the run still run.');
    }

    public function testOPS_03_CutOffTaskRunsNextMinute(): void
    {
        touch(self::taskFolder() . '/hold');
        $process = self::startCron();
        self::waitUntilWaitingTaskRuns($process);
        $process->stop(10);
        unlink(self::taskFolder() . '/hold');

        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
        self::mockTime($now->modify('+1 minute'));
        self::runCron();

        self::assertSame(2, self::runs('WaitingTask'), 'The task cut off runs at the next minute.');
        self::assertSame(1, self::runs('NotingTask'), 'A task that ended does not run again at the next minute.');
    }

    public function testOPS_03_RunningTaskSkipped(): void
    {
        touch(self::taskFolder() . '/hold');
        $process = self::startCron();
        self::waitUntilWaitingTaskRuns($process);

        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
        self::mockTime($now);
        self::runCron();
        self::assertSame(1, self::runs('WaitingTask'), 'The task does not run while another process holds its lock.');

        $process->stop(10);
        unlink(self::taskFolder() . '/hold');
        self::mockTime($now->modify('+1 minute'));
        self::runCron();
        self::assertSame(2, self::runs('WaitingTask'), 'The skipped task is not recorded as run.');
    }

    public function testMOD_09_ModuleTaskRuns(): void
    {
        self::runCron();

        self::assertSame(1, self::runs('NotingTask'));
    }

    private static function taskFolder(): string
    {
        return sys_get_temp_dir() . '/vereinshafen-scheduled-tasks';
    }

    private static function berlin(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('Europe/Berlin'));
    }

    private static function runCron(): void
    {
        $application = new Application(self::$kernel ?? self::bootKernel());
        $application->setAutoExit(false);
        new ApplicationTester($application)->run(['command' => 'app:cron']);
    }

    /**
     * Starts app:cron in a process of its own, at the real time.
     */
    private static function startCron(): Process
    {
        $process = new Process(['php', __DIR__ . '/run-cron.php', self::modulesDirectory()], timeout: 60);
        $process->start();

        return $process;
    }

    private static function waitUntilWaitingTaskRuns(Process $process): void
    {
        $deadline = microtime(true) + 20;
        while (self::runs('WaitingTask') === 0) {
            if (!$process->isRunning() || microtime(true) > $deadline) {
                $process->stop(10);
                self::fail('WaitingTask did not start: ' . $process->getOutput() . $process->getErrorOutput());
            }
            usleep(20_000);
        }
    }

    private static function runs(string $task): int
    {
        $file = self::taskFolder() . '/' . $task . '.runs';

        return is_file($file) ? substr_count((string) file_get_contents($file), "\n") : 0;
    }
}
