<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Vereinshafen\Core\Background\CronToken;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/**
 * The take-over where no process can be started, as on shared hosting: the application runs in PHP's own web server
 * with proc_open disabled, and the requests of visitors or of the cron address do the work.
 */
#[SkipDatabaseRollback]
final class ModuleTakeOverWithoutProcessesTest extends ModuleTestCase
{
    /** At most this many requests for one take-over; a take-over that needs more does not end. */
    private const int MAX_REQUESTS = 30;

    /** Seconds the web server may take to accept connections, and one request to answer. */
    private const float SERVER_START_SECONDS = 10.0;
    private const float REQUEST_SECONDS = 30.0;

    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        yield 'GET requests' => ['get'];
        yield 'cron address' => ['cron'];
    }

    #[Test]
    #[DataProvider('cases')]
    public function MOD_20_TakeOverWithoutProcesses(string $case): void
    {
        $admin = AdminFixture::create(self::createClient());
        $token = $case === 'cron' ? self::cronToken() : '';
        self::ensureKernelShutdown();
        $steady = self::moduleWithPage('steady');
        $gamma = self::moduleWithPage('gamma');
        self::writeState((new ModuleState())->with(self::storedEntry($steady, 'steady'))->with(self::storedEntry($gamma, 'gamma')));
        self::newModuleVersion($gamma, '2.0.0');

        [$server, $http] = self::server();
        try {
            // The request that finds the module held.
            $response = $http->request('GET', '/login');
            self::assertSame(200, $response->getStatusCode(), self::serverOutput($server));
            self::assertFileExists(self::takeOverQueue(), 'The request that found the module held did not start its take-over.');

            for ($requests = 0; $requests < self::MAX_REQUESTS && self::taking(); ++$requests) {
                if ($case === 'cron') {
                    $http->request('GET', '/cron/' . $token)->getStatusCode();
                    continue;
                }
                $response = $http->request('GET', '/login');
                $status = $response->getStatusCode();
                if ($status === 303) {
                    self::assertSame('/login', parse_url(self::location($response), PHP_URL_PATH), 'The step did not lead back to the address of the request.');
                    continue;
                }
                self::assertSame(200, $status, self::serverOutput($server));
            }
            self::assertFalse(self::taking(), sprintf('The take-over did not end after %d requests.', self::MAX_REQUESTS));
            self::assertGreaterThan(0, $requests, 'The take-over ended without the requests.');
            if ($case === 'get') {
                self::assertSame(200, $http->request('GET', '/login')->getStatusCode(), 'A request after the end of the take-over did not reach the application.');
            }
        } finally {
            $server->stop();
        }

        $entry = self::readState()->modules['gamma'];
        self::assertSame('2.0.0', $entry->installedVersion);
        self::assertNull($entry->faulty, 'The take-over failed.');
        self::assertTrue($entry->enabled);

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $client->request('GET', '/gamma');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('gamma 2.0.0', $client->getResponse()->getContent());
    }

    /** Whether a take-over is queued. */
    private static function taking(): bool
    {
        clearstatcache();

        return is_file(self::takeOverQueue());
    }

    private static function cronToken(): string
    {
        $token = self::getContainer()->get(CronToken::class);
        self::assertInstanceOf(CronToken::class, $token);

        return $token->get();
    }

    /**
     * PHP's web server with the front controller of the application and proc_open disabled, and a client for it
     * that does not follow redirects.
     *
     * @return array{Process, HttpClientInterface}
     */
    private static function server(): array
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket, 'No free port.');
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $projectDir = dirname(__DIR__, 2);
        // A production php.ini hides the process environment from a cli-server request; variables_order restores it.
        $server = new Process(
            [PHP_BINARY, '-d', 'variables_order=EGPCS', '-d', 'disable_functions=proc_open', '-S', $address, '-t', $projectDir . '/public', $projectDir . '/public/index.php'],
            $projectDir . '/public',
            ['APP_ENV' => 'test'],
            null,
            null
        );
        $server->start();

        $deadline = microtime(true) + self::SERVER_START_SECONDS;
        while (($connection = @stream_socket_client('tcp://' . $address, timeout: 1)) === false) {
            self::assertTrue($server->isRunning(), 'The web server ended: ' . self::serverOutput($server));
            if (microtime(true) > $deadline) {
                $server->stop();
                self::fail('The web server did not accept connections: ' . self::serverOutput($server));
            }
            usleep(50_000);
        }
        fclose($connection);

        $http = HttpClient::createForBaseUri('http://' . $address, ['max_redirects' => 0, 'timeout' => self::REQUEST_SECONDS, 'max_duration' => self::REQUEST_SECONDS]);

        return [$server, $http];
    }

    private static function location(ResponseInterface $response): string
    {
        $location = $response->getHeaders(false)['location'][0] ?? null;
        self::assertIsString($location, 'The redirect has no address.');

        return $location;
    }

    private static function serverOutput(Process $server): string
    {
        return $server->getOutput() . $server->getErrorOutput();
    }
}
