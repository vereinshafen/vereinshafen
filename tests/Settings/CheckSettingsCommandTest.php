<?php

namespace Vereinshafen\Tests\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Vereinshafen\Tests\ModulesDirectory;

final class CheckSettingsCommandTest extends KernelTestCase
{
    use ModulesDirectory;

    /** @var array<string, string|false> */
    private array $originalSettings = [];

    /**
     * @return iterable<string, array{string}>
     */
    public static function missingSettings(): iterable
    {
        yield 'APP_SECRET unset' => ['APP_SECRET'];
        yield 'DATABASE_URL unset' => ['DATABASE_URL'];
    }

    #[DataProvider('missingSettings')]
    public function testOPS_02_Missing(string $setting): void
    {
        self::setSetting($setting, null);

        $tester = $this->runCheck();

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($setting, $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{array<string, string>, ?string}>
     */
    public static function settings(): iterable
    {
        yield 'APP_SECRET empty' => [['APP_SECRET' => ''], 'APP_SECRET'];
        // Nothing listens on port 1, so the connection is refused at once.
        yield 'DATABASE_URL to a host that does not answer' => [
            ['DATABASE_URL' => 'postgresql://test:test@127.0.0.1:1/test?serverVersion=19&charset=utf8'],
            'DATABASE_URL'
        ];
        yield 'APP_URL with a path' => [['APP_URL' => 'https://verein.example/hafen'], 'APP_URL'];
        yield 'APP_URL ending in /' => [['APP_URL' => 'https://verein.example/'], 'APP_URL'];
        yield 'APP_URL no http or https address' => [['APP_URL' => 'ftp://verein.example'], 'APP_URL'];
        yield 'APP_URL https://verein.example' => [['APP_URL' => 'https://verein.example'], null];
        yield 'both right' => [[], null];
    }

    /**
     * @param array<string, string> $settings
     */
    #[DataProvider('settings')]
    public function testOPS_02_Wrong(array $settings, ?string $wrongSetting): void
    {
        foreach ($settings as $name => $value) {
            $this->setSetting($name, $value);
        }

        $tester = $this->runCheck();

        if ($wrongSetting === null) {
            self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

            return;
        }
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($wrongSetting, $tester->getDisplay());
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach ($this->originalSettings as $name => $value) {
            $this->putSetting($name, $value === false ? null : $value);
        }
    }

    private function runCheck(): ApplicationTester
    {
        $application = new Application(self::bootKernel());
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'app:check-settings']);

        return $tester;
    }

    /**
     * Changes an environment variable for this test; null unsets it.
     */
    private function setSetting(string $name, ?string $value): void
    {
        $this->originalSettings[$name] ??= getenv($name);
        $this->putSetting($name, $value);
    }

    private function putSetting(string $name, ?string $value): void
    {
        if ($value === null) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);

            return;
        }
        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv($name . '=' . $value);
    }
}
