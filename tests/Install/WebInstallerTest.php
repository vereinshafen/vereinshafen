<?php

namespace Vereinshafen\Core\Tests\Install;

use Doctrine\DBAL\Connection;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Install\DatabaseAccess;
use Vereinshafen\Core\Install\DatabaseAccessException;
use Vereinshafen\Core\Install\WebInstaller;

final class WebInstallerTest extends KernelTestCase
{
    /** What an unpacked archive brings besides the code; the installer may read these. */
    private const array SHIPPED = ['templates', 'translations', 'public'];

    /** @var list<string> */
    private array $projectDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->projectDirs as $projectDir) {
            (new Filesystem())->remove($projectDir);
        }
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, list<string>|null, bool, string}> case => PHP version, loaded extensions, var/ a regular file, what the page names
     */
    public static function missing(): iterable
    {
        $extensions = array_values(array_filter(get_loaded_extensions(), static fn(string $name): bool => strtolower($name) !== 'intl'));
        yield 'extension' => [PHP_VERSION, $extensions, false, 'intl'];
        yield 'version' => ['8.3.12', null, false, '8.4'];
        yield 'folder' => [PHP_VERSION, null, true, 'var'];
    }

    /** @param list<string>|null $extensions null for the loaded ones */
    #[Test]
    #[DataProvider('missing')]
    public function HOST_01_RequirementsMissing(string $phpVersion, ?array $extensions, bool $varIsFile, string $named): void
    {
        $projectDir = $this->projectDir();
        if ($varIsFile) {
            // A folder that cannot be written, also for root: var/ is a regular file.
            (new Filesystem())->remove($projectDir . '/var');
            file_put_contents($projectDir . '/var', '');
        }

        $installer = new WebInstaller($projectDir, phpVersion: $phpVersion, extensions: $extensions ?? get_loaded_extensions());
        $response = $installer->handle('GET', self::server(), []);

        self::assertStringContainsString($named, $response->body);
        self::assertStringNotContainsString('<form', $response->body, 'A form is shown although a requirement is missing.');
    }

    #[Test]
    public function HOST_01_WritesConfiguration(): void
    {
        $secrets = [];
        foreach ([
            [self::server(https: true, host: 'verein.example:8443', port: '8443'), 'https://verein.example:8443'],
            [self::server(https: false, host: 'verein.example', port: '80'), 'http://verein.example'],
        ] as [$server, $appUrl]) {
            $projectDir = $this->projectDir();
            $response = (new WebInstaller($projectDir))->handle('POST', $server, $this->form(null));

            self::assertSame(303, $response->status);
            self::assertSame('/', $response->headers['Location'] ?? null);
            self::assertFileExists($projectDir . '/.env.local.php');
            $config = require $projectDir . '/.env.local.php';
            self::assertIsArray($config);
            self::assertIsString($config['DATABASE_URL'] ?? null);
            self::assertNotSame('', $config['DATABASE_URL']);
            self::assertIsString($config['APP_SECRET'] ?? null);
            self::assertGreaterThanOrEqual(32, strlen($config['APP_SECRET']));
            self::assertSame($appUrl, $config['APP_URL'] ?? null);
            self::assertSame('prod', $config['APP_ENV'] ?? null);
            $secrets[] = $config['APP_SECRET'];
        }
        self::assertNotSame($secrets[0], $secrets[1], 'Two installations got the same APP_SECRET.');

        // A failing connection writes nothing and shows its message at the form.
        $projectDir = $this->projectDir();
        $before = self::files($projectDir);
        $form = $this->form('Wrong-' . bin2hex(random_bytes(6)));
        $response = (new WebInstaller($projectDir))->handle('POST', self::server(), $form);

        self::assertFileDoesNotExist($projectDir . '/.env.local.php');
        self::assertSame($before, self::files($projectDir), 'A failing connection wrote a file.');
        self::assertStringContainsString('<form', $response->body);
        self::assertStringContainsString(htmlspecialchars(self::failure($form), ENT_QUOTES), $response->body);
    }

    /** An empty application folder as the archive leaves it, with var/ and its data directory. */
    private function projectDir(): string
    {
        $projectDir = sys_get_temp_dir() . '/vereinshafen-install-' . bin2hex(random_bytes(6));
        mkdir($projectDir . '/var/data', 0o777, true);
        foreach (self::SHIPPED as $folder) {
            symlink(dirname(__DIR__, 2) . '/' . $folder, $projectDir . '/' . $folder);
        }
        $this->projectDirs[] = $projectDir;

        return $projectDir;
    }

    /** @return array<string, string> */
    private static function server(bool $https = true, string $host = 'verein.example', string $port = '443'): array
    {
        return array_filter([
            'HTTPS' => $https ? 'on' : null,
            'HTTP_HOST' => $host,
            'SERVER_NAME' => explode(':', $host)[0],
            'SERVER_PORT' => $port,
            'REQUEST_URI' => '/',
        ], static fn(?string $value): bool => $value !== null);
    }

    /**
     * The form filled in with the database of the tests.
     *
     * @return array<string, string> the fields, named like the parameters of DatabaseAccess
     */
    private function form(?string $wrongPassword): array
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $params = $connection->getParams();

        return [
            'driver' => ($params['driver'] ?? '') === 'pdo_pgsql' ? 'postgresql' : 'mariadb',
            'host' => (string) ($params['host'] ?? 'localhost'),
            'port' => isset($params['port']) ? (string) $params['port'] : '',
            'name' => (string) ($params['dbname'] ?? ''),
            'user' => (string) ($params['user'] ?? ''),
            'password' => $wrongPassword ?? (string) ($params['password'] ?? ''),
        ];
    }

    /** @param array<string, string> $form */
    private static function failure(array $form): string
    {
        $driver = $form['driver'] === 'postgresql' ? 'postgresql' : 'mariadb';
        try {
            (new DatabaseAccess($driver, $form['host'], $form['port'] === '' ? null : (int) $form['port'], $form['name'], $form['user'], $form['password']))->probe();
        } catch (DatabaseAccessException $failure) {
            return $failure->getMessage();
        }
        self::fail('The connection with a wrong password succeeded.');
    }

    /** @return list<string> every path below the folder, without the shipped folders */
    private static function files(string $projectDir): array
    {
        $paths = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($projectDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $path => $file) {
            $relative = substr((string) $path, strlen($projectDir) + 1);
            if (!in_array(explode('/', $relative)[0], self::SHIPPED, true)) {
                $paths[] = $relative;
            }
        }
        sort($paths);

        return $paths;
    }
}
