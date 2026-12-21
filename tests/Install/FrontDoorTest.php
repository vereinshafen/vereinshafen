<?php

namespace Vereinshafen\Core\Tests\Install;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Install\FrontDoor;
use Vereinshafen\Core\Install\FrontDoorRoute;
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
}
