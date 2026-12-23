<?php

namespace Vereinshafen\Core\Tests\Install;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Vereinshafen\Core\Install\FrontDoor;
use Vereinshafen\Core\Install\FrontDoorRoute;
use Vereinshafen\Core\Install\UpdatePage;
use Vereinshafen\Core\Version;

final class FrontDoorTest extends TestCase
{
    private const string DATABASE_URL = 'mysql://verein:secret@localhost:3306/verein?serverVersion=11.8.10-MariaDB';

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/vereinshafen-door-' . bin2hex(random_bytes(6));
        mkdir($this->projectDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    /**
     * @return iterable<string, array{list<string>, array<string, mixed>, string}> files in the application folder, the real environment, the route
     */
    public static function folders(): iterable
    {
        yield 'empty folder' => [[], [], 'Installer'];
        yield '.env' => [['.env'], [], 'Application'];
        yield 'real DATABASE_URL' => [[], ['DATABASE_URL' => self::DATABASE_URL], 'Application'];
        yield '.env.local.php without installed.json' => [['.env.local.php'], [], 'Schema'];
        yield '.env.local.php with installed.json' => [['.env.local.php', 'installed.json'], [], 'Application'];
    }

    /**
     * @param list<string>         $files
     * @param array<string, mixed> $env
     */
    #[Test]
    #[DataProvider('folders')]
    public function HOST_01_RoutesByConfiguration(array $files, array $env, string $route): void
    {
        foreach ($files as $file) {
            match ($file) {
                '.env' => file_put_contents($this->projectDir . '/.env', 'DATABASE_URL="' . self::DATABASE_URL . "\"\n"),
                '.env.local.php' => file_put_contents($this->projectDir . '/.env.local.php', '<?php return ' . var_export([
                    'DATABASE_URL' => self::DATABASE_URL,
                    'APP_SECRET' => str_repeat('ab', 32),
                    'APP_URL' => 'https://verein.example',
                    'APP_ENV' => 'prod',
                ], true) . ";\n"),
                'installed.json' => (static function (string $dataDir): void {
                    mkdir($dataDir, 0o777, true);
                    file_put_contents($dataDir . '/installed.json', json_encode(['version' => Version::CURRENT]));
                })($this->projectDir . '/var/data'),
                default => self::fail('Unknown file ' . $file),
            };
        }

        self::assertSame(constant(FrontDoorRoute::class . '::' . $route), FrontDoor::route($this->projectDir, $env));
    }

    /**
     * @return iterable<string, array{string, string, string}> path, version in installed.json, the route
     */
    public static function versions(): iterable
    {
        yield 'older at /' => ['/', '0.0.1', 'Update'];
        yield 'older at /login' => ['/login', '0.0.1', 'Update'];
        yield 'older at /cron/x' => ['/cron/x', '0.0.1', 'Update'];
        yield 'same' => ['/login', Version::CURRENT, 'Application'];
        yield 'newer' => ['/', '99.0.0', 'Update'];
    }

    #[Test]
    #[DataProvider('versions')]
    public function HOST_04_RoutesToUpdate(string $path, string $installed, string $route): void
    {
        $dataDir = $this->installation($installed);

        self::assertSame(constant(FrontDoorRoute::class . '::' . $route), FrontDoor::route($this->projectDir, [], $path));

        if (version_compare($installed, Version::CURRENT, '>')) {
            // The refusal page: nothing runs, also nothing to log in for.
            $saved = [$_SERVER['VEREINSHAFEN_DATA_DIR'] ?? null, $_ENV['VEREINSHAFEN_DATA_DIR'] ?? null];
            $_SERVER['VEREINSHAFEN_DATA_DIR'] = $_ENV['VEREINSHAFEN_DATA_DIR'] = $dataDir;
            try {
                $page = new UpdatePage(dirname(__DIR__, 2), ['DATABASE_URL' => self::DATABASE_URL, 'APP_SECRET' => str_repeat('ab', 32)]);
                $response = $page->handle('GET', $path, ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path, 'REMOTE_ADDR' => '192.0.2.1'], [], []);
            } finally {
                unset($_SERVER['VEREINSHAFEN_DATA_DIR'], $_ENV['VEREINSHAFEN_DATA_DIR']);
                if ($saved[0] !== null) {
                    $_SERVER['VEREINSHAFEN_DATA_DIR'] = $saved[0];
                }
                if ($saved[1] !== null) {
                    $_ENV['VEREINSHAFEN_DATA_DIR'] = $saved[1];
                }
            }

            self::assertNotSame(303, $response->status);
            self::assertStringNotContainsString('<form', $response->body, 'The refusal page offers to start the update.');
            self::assertSame(json_encode(['version' => $installed]), file_get_contents($dataDir . '/installed.json'));
            self::assertSame(['installed.json'], array_values(array_diff(scandir($dataDir) ?: [], ['.', '..'])), 'The refusal page wrote into the data directory.');
        }
    }

    /**
     * @return iterable<string, array{string, string, bool, string}> path, version in installed.json, maintenance file removed again, the route
     */
    public static function maintenance(): iterable
    {
        yield '/' => ['/', Version::CURRENT, false, 'Maintenance'];
        yield '/login' => ['/login', Version::CURRENT, false, 'Maintenance'];
        yield '/cron/x' => ['/cron/x', Version::CURRENT, false, 'Maintenance'];
        yield 'update pending' => ['/', '0.0.1', false, 'Maintenance'];
        yield 'file removed' => ['/login', Version::CURRENT, true, 'Application'];
    }

    #[Test]
    #[DataProvider('maintenance')]
    public function HOST_08_Maintenance(string $path, string $installed, bool $removed, string $route): void
    {
        $dataDir = $this->installation($installed);
        mkdir($dataDir . '/emergency');
        // Any content, also none, switches it on.
        file_put_contents($dataDir . '/emergency/maintenance', '');
        if ($removed) {
            unlink($dataDir . '/emergency/maintenance');
        }

        self::assertSame(constant(FrontDoorRoute::class . '::' . $route), FrontDoor::route($this->projectDir, [], $path));

        if ($route === 'Maintenance') {
            $response = self::frontController($path, ['VEREINSHAFEN_DATA_DIR' => $dataDir]);
            self::assertSame(503, $response['status'], $response['body']);
            self::assertStringContainsStringIgnoringCase('Wartung', $response['body'], 'The answer is not the maintenance page.');
        }
    }

    /** @return iterable<string, array{string, ?string}> address of the request, the address of the redirect (null: any local one) */
    public static function takeOverAddresses(): iterable
    {
        yield '//evil.example/x' => ['//evil.example/x', null];
        yield '/\\evil.example' => ['/\\evil.example', null];
        yield '/members?page=2' => ['/members?page=2', '/members?page=2'];
    }

    #[Test]
    #[DataProvider('takeOverAddresses')]
    public function SEC_02_TakeOverRedirectStaysLocal(string $requestUri, ?string $expected): void
    {
        $dataDir = $this->installation(Version::CURRENT);
        mkdir($dataDir . '/run');
        // A take-over waits for a module that is not there: the run goes on with its next step.
        file_put_contents($dataDir . '/run/takeover-modules.json', json_encode(['sec02absent']));
        $saved = [$_SERVER['VEREINSHAFEN_DATA_DIR'] ?? null, $_ENV['VEREINSHAFEN_DATA_DIR'] ?? null];
        $_SERVER['VEREINSHAFEN_DATA_DIR'] = $_ENV['VEREINSHAFEN_DATA_DIR'] = $dataDir;
        try {
            $response = FrontDoor::takeOverStep(dirname(__DIR__, 2), array_filter($_SERVER + $_ENV, is_string(...)), $requestUri);
        } finally {
            unset($_SERVER['VEREINSHAFEN_DATA_DIR'], $_ENV['VEREINSHAFEN_DATA_DIR']);
            if ($saved[0] !== null) {
                $_SERVER['VEREINSHAFEN_DATA_DIR'] = $saved[0];
            }
            if ($saved[1] !== null) {
                $_ENV['VEREINSHAFEN_DATA_DIR'] = $saved[1];
            }
        }

        self::assertNotNull($response, 'The take-over step answered with no redirect.');
        self::assertSame(303, $response->status);
        $location = $response->headers['Location'] ?? '';
        self::assertMatchesRegularExpression('~^/(?![/\\\\])~', $location, sprintf('The redirect of "%s" leaves the installation: "%s".', $requestUri, $location));
        if ($expected !== null) {
            self::assertSame($expected, $location);
        }
    }

    /**
     * An installed application in the temporary folder: .env.local.php and installed.json with $version.
     *
     * @return string the data directory
     */
    private function installation(string $version): string
    {
        $dataDir = $this->projectDir . '/var/data';
        file_put_contents($this->projectDir . '/.env.local.php', '<?php return ' . var_export([
            'DATABASE_URL' => self::DATABASE_URL,
            'APP_SECRET' => str_repeat('ab', 32),
            'APP_URL' => 'https://verein.example',
            'APP_ENV' => 'prod',
        ], true) . ";\n");
        mkdir($dataDir, 0o777, true);
        file_put_contents($dataDir . '/installed.json', json_encode(['version' => $version]));

        return $dataDir;
    }

    /**
     * One GET request through public/index.php of this application in a PHP process of its own, as the web server makes it.
     *
     * @param array<string, string> $env added to the environment of the process
     *
     * @return array{status: int|false, body: string, classes: list<string>} the status, the body and the classes declared until the request ended
     */
    public static function frontController(string $path, array $env): array
    {
        $projectDir = dirname(__DIR__, 2);
        $scratch = sys_get_temp_dir() . '/vereinshafen-request-' . bin2hex(random_bytes(6));
        mkdir($scratch);
        try {
            file_put_contents($scratch . '/prepend.php', <<<'PHP'
                <?php
                register_shutdown_function(static function (): void {
                    file_put_contents((string) getenv('VEREINSHAFEN_TEST_REPORT'), json_encode(['status' => http_response_code(), 'classes' => get_declared_classes()]));
                });

                PHP);
            $process = new Process(
                [PHP_BINARY, '-d', 'auto_prepend_file=' . $scratch . '/prepend.php', $projectDir . '/public/index.php'],
                $projectDir . '/public',
                $env + [
                    'REQUEST_URI' => $path,
                    'REQUEST_METHOD' => 'GET',
                    'HTTP_HOST' => 'localhost',
                    'SERVER_NAME' => 'localhost',
                    'SERVER_PORT' => '80',
                    'VEREINSHAFEN_TEST_REPORT' => $scratch . '/report.json',
                ],
                null,
                60
            );
            $process->run();
            self::assertFileExists($scratch . '/report.json', 'The request ended without a report: ' . $process->getErrorOutput());
            $report = json_decode((string) file_get_contents($scratch . '/report.json'), true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($report);
            self::assertIsArray($report['classes'] ?? null);

            return [
                'status' => is_int($report['status'] ?? null) ? $report['status'] : false,
                'body' => $process->getOutput(),
                'classes' => array_values(array_filter($report['classes'], 'is_string')),
            ];
        } finally {
            (new Filesystem())->remove($scratch);
        }
    }
}
