<?php

namespace Vereinshafen\Core\Tests\Environment;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Environment\EnvironmentCheck;
use Vereinshafen\Core\Environment\InvalidEnvironmentException;
use Vereinshafen\Core\Kernel;

final class EnvironmentCheckTest extends TestCase
{
    /** Stands in a case for a path below a regular file, which cannot be created or written. */
    private const string BELOW_A_FILE = '%below-a-file%';

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/vereinshafen-env-' . bin2hex(random_bytes(6));
        mkdir($this->projectDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    /**
     * @return iterable<string, array{array<string, string|null>, string|null}>
     */
    public static function environments(): iterable
    {
        yield 'DATABASE_URL missing' => [['DATABASE_URL' => null], 'DATABASE_URL'];
        yield 'DATABASE_URL with an unsupported scheme' => [['DATABASE_URL' => 'sqlite:///var/data/app.db'], 'DATABASE_URL'];
        yield 'APP_SECRET missing' => [['APP_SECRET' => null], 'APP_SECRET'];
        yield 'APP_SECRET shorter than 16 characters' => [['APP_SECRET' => 'abcdefghijklmno'], 'APP_SECRET'];
        yield 'APP_URL missing' => [['APP_URL' => null], 'APP_URL'];
        yield 'APP_URL not an absolute http(s) URL' => [['APP_URL' => 'verein.example.org'], 'APP_URL'];
        yield 'VEREINSHAFEN_DATA_DIR not writable' => [['VEREINSHAFEN_DATA_DIR' => self::BELOW_A_FILE], 'VEREINSHAFEN_DATA_DIR'];
        yield 'TRUSTED_PROXIES not an address list' => [['TRUSTED_PROXIES' => 'not-an-address'], 'TRUSTED_PROXIES'];
        yield 'VEREINSHAFEN_SAFE_MODE neither empty, 0 nor 1' => [['VEREINSHAFEN_SAFE_MODE' => 'yes'], 'VEREINSHAFEN_SAFE_MODE'];
        yield 'a complete valid set' => [[], null];
    }

    /**
     * @param array<string, string|null> $overrides
     */
    #[Test]
    #[DataProvider('environments')]
    public function OPS_03_MissingOrWrongVariableIsNamed(array $overrides, ?string $refused): void
    {
        $env = array_merge(self::validEnvironment(), $overrides);
        if ($env['VEREINSHAFEN_DATA_DIR'] === self::BELOW_A_FILE) {
            file_put_contents($this->projectDir . '/blocker', '');
            $env['VEREINSHAFEN_DATA_DIR'] = $this->projectDir . '/blocker/data';
        }

        try {
            (new EnvironmentCheck())->check($env, $this->projectDir);
        } catch (InvalidEnvironmentException $refusal) {
            self::assertSame($refused, $refusal->variable, 'The check refused another variable: ' . $refusal->getMessage());
            self::assertStringContainsString((string) $refused, $refusal->getMessage());

            return;
        }

        self::assertNull($refused, sprintf('The check accepted a wrong %s.', $refused));
        self::assertDirectoryExists($this->projectDir . '/var/data', 'The default data directory was not created.');
        self::assertDirectoryIsWritable($this->projectDir . '/var/data');
    }

    #[Test]
    public function OPS_03_StartStopsWithTheMessage(): void
    {
        $saved = ['server' => $_SERVER['APP_SECRET'] ?? null, 'env' => $_ENV['APP_SECRET'] ?? null];
        $_SERVER['APP_SECRET'] = '';
        $_ENV['APP_SECRET'] = '';

        $kernel = new Kernel('test', true);
        try {
            $kernel->boot();
            self::fail('The kernel started without APP_SECRET.');
        } catch (InvalidEnvironmentException $refusal) {
            self::assertSame('APP_SECRET', $refusal->variable);
            self::assertStringContainsString('APP_SECRET', $refusal->getMessage());
        } finally {
            self::restore('APP_SECRET', $saved);
        }

        try {
            $kernel->getContainer();
            self::fail('The container was built although the environment was refused.');
        } catch (LogicException) {
            // no container: the start stopped before building it
        }
    }

    /**
     * @return array<string, string|null>
     */
    private static function validEnvironment(): array
    {
        return [
            'DATABASE_URL' => 'postgresql://app:secret@db:5432/app?serverVersion=19&charset=utf8',
            'APP_SECRET' => 'f3a9c1d7e5b24a6c8d0e2f4a6b8c0d1e',
            'APP_URL' => 'https://verein.example.org',
            'VEREINSHAFEN_DATA_DIR' => null,
            'TRUSTED_PROXIES' => '127.0.0.1,10.0.0.0/8',
        ];
    }

    /**
     * @param array{server: mixed, env: mixed} $saved
     */
    private static function restore(string $name, array $saved): void
    {
        if ($saved['server'] === null) {
            unset($_SERVER[$name]);
        } else {
            $_SERVER[$name] = $saved['server'];
        }
        if ($saved['env'] === null) {
            unset($_ENV[$name]);
        } else {
            $_ENV[$name] = $saved['env'];
        }
    }
}
