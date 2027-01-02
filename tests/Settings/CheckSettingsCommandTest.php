<?php

namespace Vereinshafen\Tests\Settings;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Vereinshafen\Tests\ChangesEnvironment;
use Vereinshafen\Tests\ModulesDirectory;

final class CheckSettingsCommandTest extends KernelTestCase
{
    use ChangesEnvironment;
    use ModulesDirectory;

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
        $this->setEnvironmentVariable($setting, null);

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
    #[SkipDatabaseRollback]
    public function testOPS_02_Wrong(array $settings, ?string $wrongSetting): void
    {
        foreach ($settings as $name => $value) {
            $this->setEnvironmentVariable($name, $value);
        }

        $tester = $this->runCheck();

        if ($wrongSetting === null) {
            self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

            return;
        }
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($wrongSetting, $tester->getDisplay());
    }

    public function testMAIL_20_WithoutHostStarts(): void
    {
        $this->setEnvironmentVariable('MAIL_HOST', null);
        $this->setEnvironmentVariable('MAIL_PORT', 'abc');
        $this->setEnvironmentVariable('MAIL_SENDER', 'keine Adresse');
        $this->setEnvironmentVariable('MAIL_VERIFY_CERTIFICATE', 'ja');

        $tester = $this->runCheck();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    public function testMAIL_20_Missing(): void
    {
        $this->setMailSettings(['MAIL_SENDER' => null]);

        $tester = $this->runCheck();

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('MAIL_SENDER', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{array<string, string>, ?string}>
     */
    public static function mailSettings(): iterable
    {
        yield 'MAIL_PORT abc' => [['MAIL_PORT' => 'abc'], 'MAIL_PORT'];
        yield 'MAIL_PORT 0' => [['MAIL_PORT' => '0'], 'MAIL_PORT'];
        yield 'MAIL_PORT 70000' => [['MAIL_PORT' => '70000'], 'MAIL_PORT'];
        yield 'MAIL_SENDER no address' => [['MAIL_SENDER' => 'keine Adresse'], 'MAIL_SENDER'];
        yield 'MAIL_VERIFY_CERTIFICATE ja' => [['MAIL_VERIFY_CERTIFICATE' => 'ja'], 'MAIL_VERIFY_CERTIFICATE'];
        yield 'all right' => [[], null];
    }

    /**
     * @param array<string, string> $settings
     */
    #[DataProvider('mailSettings')]
    public function testMAIL_20_Wrong(array $settings, ?string $wrongSetting): void
    {
        $this->setMailSettings($settings);

        $tester = $this->runCheck();

        if ($wrongSetting === null) {
            self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

            return;
        }
        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($wrongSetting, $tester->getDisplay());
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
     * Sets the mail variables to right values for the test server "mailpit", with these changes; null unsets one.
     *
     * @param array<string, ?string> $changes
     */
    private function setMailSettings(array $changes): void
    {
        $rightValues = [
            'MAIL_HOST' => 'mailpit',
            'MAIL_PORT' => '1025',
            'MAIL_USERNAME' => 'vorstand-login',
            'MAIL_PASSWORD' => 'vorstand-passwort',
            'MAIL_SENDER' => 'vorstand@example.org',
            'MAIL_VERIFY_CERTIFICATE' => 'false'
        ];
        foreach ([...$rightValues, ...$changes] as $name => $value) {
            $this->setEnvironmentVariable($name, $value);
        }
    }
}
