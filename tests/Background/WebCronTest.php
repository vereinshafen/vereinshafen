<?php

namespace Vereinshafen\Core\Tests\Background;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Symfony\Component\Messenger\MessageBusInterface;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Background\CronToken;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** Background work through /cron/{token}; the messages are those of a module written here, which notes what it handled in a file. */
final class WebCronTest extends ModuleTestCase
{
    /** The class of the message Note in the module of the current test. */
    private static string $note = '';

    private const string MESSAGE = <<<'PHP'
        #[\Symfony\Component\Messenger\Attribute\AsMessage('async')]
        final readonly class Note
        {
            public function __construct(public string $text, public int $micros = 0)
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
                usleep($note->micros);
            }
        }
        PHP;

    /** @return iterable<string, array{string}> */
    public static function tokens(): iterable
    {
        yield 'right' => ['right'];
        yield 'wrong' => ['wrong'];
        yield 'before any token exists' => ['none'];
    }

    #[Test]
    #[DataProvider('tokens')]
    public function HOST_07_NeedsTheToken(string $case): void
    {
        $client = self::clientWithNotes();
        self::dispatch($client, 'message');
        $queue = self::queue();
        self::assertCount(1, $queue);

        $guess = bin2hex(random_bytes(32));
        if ($case === 'none') {
            self::assertFalse(self::token($client)->matches($guess), 'Before any token exists no token matches.');
            $token = null;
            $path = '/cron/' . $guess;
        } else {
            $token = self::token($client)->get();
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
            $path = '/cron/' . ($case === 'right' ? $token : $guess);
        }

        $client->request('GET', $path);

        if ($case === 'right') {
            self::assertResponseStatusCodeSame(200);
            self::assertSame('ok', $client->getResponse()->getContent());
            self::assertSame(['message'], self::log());
            self::assertSame([], self::queue());
        } else {
            self::assertResponseStatusCodeSame(404);
            self::assertSame([], self::log());
            self::assertSame($queue, self::queue());
        }

        // Created once, it stays the same in every later request.
        $first = $token ?? self::token($client)->get();
        self::ensureKernelShutdown();
        $client = self::createClient();
        $second = self::token($client)->get();
        self::assertSame($first, $second);
        $third = self::token($client)->get();
        self::assertSame($second, $third);
        self::assertTrue(self::token($client)->matches($first));
        if ($case === 'none') {
            self::assertFalse(self::token($client)->matches($guess));
        }
    }

    #[Test]
    public function HOST_07_ShortSlice(): void
    {
        $client = self::clientWithNotes();
        // Each message takes longer than the whole slice.
        self::dispatch($client, 'first', 1_100_000);
        self::dispatch($client, 'second', 1_100_000);
        self::assertCount(2, self::queue());

        $runner = $client->getContainer()->get(CronRunner::class);
        self::assertInstanceOf(CronRunner::class, $runner);
        self::assertTrue($runner->run(1));

        self::assertSame(['first'], self::log());
        $left = self::queue();
        self::assertCount(1, $left);
        self::assertStringContainsString('second', (string) $left[0]['body']);
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function HOST_07_OneCallAtATime(): void
    {
        $client = self::clientWithNotes();
        self::dispatch($client, 'waiting');
        $queue = self::queue();
        $token = self::token($client)->get();

        // Another request holds the lock of background work through a connection of its own.
        $other = DriverManager::getConnection(self::connection()->getParams());
        $lock = (new LockFactory(new DoctrineDbalStore($other, ['db_table' => 'core__lock'])))->createLock(CronRunner::LOCK, 300, false);
        self::assertTrue($lock->acquire());
        try {
            $started = microtime(true);
            $client->request('GET', '/cron/' . $token);
            self::assertResponseStatusCodeSame(200);
            self::assertSame('busy', $client->getResponse()->getContent());
            self::assertStringStartsWith('text/plain', (string) $client->getResponse()->headers->get('Content-Type'));
            self::assertLessThan(5.0, microtime(true) - $started, 'A busy call answers at once.');
            self::assertSame([], self::log());
            self::assertSame($queue, self::queue());
        } finally {
            $lock->release();
            $other->close();
        }

        $client->request('GET', '/cron/' . $token);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('ok', $client->getResponse()->getContent());
        self::assertSame(['waiting'], self::log());
        self::assertSame([], self::queue());
    }

    /** A client of an installation with an administrator and a module whose message Note is handled in the background. */
    private static function clientWithNotes(): KernelBrowser
    {
        $module = self::writePackage('notes');
        $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));
        foreach (['Note' => self::MESSAGE, 'NoteHandler' => self::HANDLER] as $class => $code) {
            $code = strtr($code, ['LOG_FILE' => var_export(self::logFile(), true)]);
            (new Filesystem())->dumpFile($module->path . '/src/' . $class . '.php', "<?php\n\nnamespace " . $namespace . ";\n\n" . $code . "\n");
        }
        self::$note = $namespace . '\\Note';
        (new Filesystem())->dumpFile(
            $module->path . '/config/services.yaml',
            sprintf("services:\n    _defaults: { autowire: true, autoconfigure: true }\n    %s\\NoteHandler: ~\n", $namespace)
        );
        self::writeState((new ModuleState())->with(self::entry(InstalledModule::fromFolder($module->path))));

        $client = self::createClient();
        AdminFixture::create($client);

        return $client;
    }

    private static function dispatch(KernelBrowser $client, string $text, int $micros = 0): void
    {
        $bus = $client->getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $class = self::$note;
        $bus->dispatch(new $class($text, $micros));
    }

    private static function token(KernelBrowser $client): CronToken
    {
        $token = $client->getContainer()->get(CronToken::class);
        self::assertInstanceOf(CronToken::class, $token);

        return $token;
    }

    /** @return list<array<string, mixed>> */
    private static function queue(): array
    {
        return self::connection()->fetchAllAssociative('SELECT id, queue_name, body, headers FROM core__messenger_messages ORDER BY id');
    }

    /** @return list<string> what the handler did, in order */
    private static function log(): array
    {
        return is_file(self::logFile()) ? file(self::logFile(), FILE_IGNORE_NEW_LINES) ?: [] : [];
    }

    private static function logFile(): string
    {
        return self::dataDir() . '/background.log';
    }
}
