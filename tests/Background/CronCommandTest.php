<?php

namespace Vereinshafen\Core\Tests\Background;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Messenger\MessageBusInterface;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** The messages, handlers and tasks are those of modules written here; each notes what it did in a file. */
final class CronCommandTest extends ModuleTestCase
{
    private const string MESSAGE = <<<'PHP'
        #[\Symfony\Component\Messenger\Attribute\AsMessage('async')]
        final readonly class Note
        {
            public function __construct(public string $text)
            {
            }
        }
        PHP;

    private const string HANDLER = <<<'PHP'
        #[\Symfony\Component\Messenger\Attribute\AsMessageHandler]
        final class NoteHandler
        {
            public function __invoke(Note $note): void
            {
                file_put_contents(LOG_FILE, $note->text . "\n", FILE_APPEND);
            }
        }
        PHP;

    private const string TASK = <<<'PHP'
        final class CLASS_NAME implements \Vereinshafen\Core\Background\ScheduledTaskInterface
        {
            public function key(): string
            {
                return TASK_KEY;
            }

            public function isDue(\DateTimeImmutable $now, ?\DateTimeImmutable $lastRun): bool
            {
                return IS_DUE;
            }

            public function run(): void
            {
                file_put_contents(LOG_FILE, TASK_KEY . "\n", FILE_APPEND);
                END_OF_RUN
            }
        }
        PHP;

    #[Test]
    public function OPS_07_MessagesSurviveARestart(): void
    {
        $gamma = self::moduleWithNotes('gamma');
        self::writeState((new ModuleState())->with(self::entry($gamma)));

        self::dispatch($gamma, 'first');
        self::assertCount(1, self::queue());
        self::assertSame([], self::log());
        self::cron();
        self::assertSame(['first'], self::log());
        self::assertSame([], self::queue());

        // A worker took the second message and was killed.
        self::dispatch($gamma, 'second');
        self::markDelivered('-9 minutes');
        self::cron();
        self::assertSame(['first'], self::log());
        self::assertCount(1, self::queue());

        self::markDelivered('-11 minutes');
        self::cron();
        self::assertSame(['first', 'second'], self::log());
        self::assertSame([], self::queue());
    }

    #[Test]
    public function OPS_07_SecondRunEndsAtOnce(): void
    {
        $gamma = self::moduleWithNotes('gamma');
        self::writeState((new ModuleState())->with(self::entry($gamma)));
        self::dispatch($gamma, 'waiting');
        $queue = self::queue();

        (new Filesystem())->mkdir(self::dataDir() . '/locks');
        $lock = (new LockFactory(new FlockStore(self::dataDir() . '/locks')))->createLock(CronRunner::LOCK);
        self::assertTrue($lock->acquire());
        self::assertSame(0, self::cron());
        self::assertSame([], self::log());
        self::assertSame($queue, self::queue());

        // It was the lock that kept the message.
        $lock->release();
        self::assertSame(0, self::cron());
        self::assertSame(['waiting'], self::log());
    }

    #[Test]
    public function OPS_07_MessagesWaitForTheirModule(): void
    {
        $gamma = self::moduleWithNotes('gamma');
        // Stands for the core: its messages have a handler in every run.
        $omega = self::moduleWithNotes('omega');
        $on = (new ModuleState())->with(self::entry($gamma))->with(self::entry($omega));
        self::writeState($on);
        self::dispatch($gamma, 'of the module');
        $waiting = self::queue();
        self::assertCount(1, $waiting);

        self::writeState($on->with(self::entry($gamma, false)));
        self::dispatch($omega, 'behind it');
        self::cron();
        self::assertSame(['behind it'], self::log());
        self::assertSame($waiting, self::queue());

        self::writeState($on);
        // The run above has touched the message, so it is offered again after the redeliver time.
        self::markDelivered('-11 minutes');
        self::cron();
        self::assertSame(['behind it', 'of the module'], self::log());
        self::assertSame([], self::queue());
    }

    #[Test]
    public function OPS_07_DueTasksRun(): void
    {
        $gamma = self::moduleWithNotes('gamma', [
            'FailingTask' => self::task('gamma.a_failing', '$lastRun === null', "throw new \\RuntimeException('The task fails.');"),
            'DueTask' => self::task('gamma.b_due', '$lastRun === null'),
            'WaitingTask' => self::task('gamma.c_waiting', 'false'),
        ]);
        self::writeState((new ModuleState())->with(self::entry($gamma)));
        self::dispatch($gamma, 'message');

        $before = self::utc('now');
        self::cron();
        $after = self::utc('now');

        self::assertSame(['gamma.a_failing', 'gamma.b_due', 'message'], self::log());
        $runs = array_column(self::connection()->fetchAllAssociative('SELECT * FROM core__task_run'), 'last_run_at', 'key');
        self::assertArrayHasKey('gamma.a_failing', $runs);
        self::assertArrayHasKey('gamma.b_due', $runs);
        self::assertArrayNotHasKey('gamma.c_waiting', $runs);
        self::assertGreaterThanOrEqual($before, $runs['gamma.b_due']);
        self::assertLessThanOrEqual($after, $runs['gamma.b_due']);

        // The stored time reaches the task: it is not due any more.
        self::cron();
        self::assertSame(['gamma.a_failing', 'gamma.b_due', 'message'], self::log());
    }

    /** Runs the command like a new process, with the current modules.json; returns the exit code. */
    private static function cron(): int
    {
        return (new CommandTester((new Application(self::bootKernel()))->find('vereinshafen:cron')))->execute([]);
    }

    private static function dispatch(InstalledModule $module, string $text): void
    {
        $class = self::namespaceOf($module) . '\Note';
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new $class($text));
    }

    /** @return list<array<string, mixed>> */
    private static function queue(): array
    {
        return self::connection()->fetchAllAssociative('SELECT id, queue_name, body, headers FROM core__messenger_messages ORDER BY id');
    }

    /** Every message in the queue was taken by a worker at this time. */
    private static function markDelivered(string $time): void
    {
        self::connection()->executeStatement('UPDATE core__messenger_messages SET delivered_at = ?', [self::utc($time)]);
    }

    private static function utc(string $time): string
    {
        return (new DateTimeImmutable($time, new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    /** @return list<string> what the handlers and tasks did, in order */
    private static function log(): array
    {
        return is_file(self::logFile()) ? file(self::logFile(), FILE_IGNORE_NEW_LINES) ?: [] : [];
    }

    private static function logFile(): string
    {
        return self::dataDir() . '/background.log';
    }

    private static function task(string $key, string $isDue, string $endOfRun = ''): string
    {
        return strtr(self::TASK, ['TASK_KEY' => var_export($key, true), 'IS_DUE' => $isDue, 'END_OF_RUN' => $endOfRun]);
    }

    /**
     * A module with the message Note and its handler.
     *
     * @param array<string, string> $tasks class name => code
     */
    private static function moduleWithNotes(string $id, array $tasks = []): InstalledModule
    {
        $module = self::writePackage($id);
        $namespace = self::namespaceOf($module);
        $services = "services:\n    _defaults: { autowire: true, autoconfigure: true }\n";
        foreach (['Note' => self::MESSAGE, 'NoteHandler' => self::HANDLER, ...$tasks] as $class => $code) {
            $code = strtr($code, ['CLASS_NAME' => $class, 'LOG_FILE' => var_export(self::logFile(), true)]);
            (new Filesystem())->dumpFile($module->path . '/src/' . $class . '.php', "<?php\n\nnamespace " . $namespace . ";\n\n" . $code . "\n");
            if ($class !== 'Note') {
                $services .= sprintf("    %s\\%s: ~\n", $namespace, $class);
            }
        }
        (new Filesystem())->dumpFile($module->path . '/config/services.yaml', $services);

        return InstalledModule::fromFolder($module->path);
    }

    private static function namespaceOf(InstalledModule $module): string
    {
        return substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));
    }
}
