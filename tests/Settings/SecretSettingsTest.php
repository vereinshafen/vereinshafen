<?php

namespace Vereinshafen\Core\Tests\Settings;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Settings\SecretUnreadableException;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

final class SecretSettingsTest extends ModuleTestCase
{
    private const string NAME = 'test.secret';
    private const string SECRET = 'Pässwort-des-Mailservers';

    #[Test]
    public function MAIL_01_SecretIsStoredEncrypted(): void
    {
        self::settings()->set(self::NAME, self::SECRET, secret: true);

        $stored = self::stored();
        foreach ([self::SECRET, trim((string) json_encode(self::SECRET), '"'), base64_encode(self::SECRET)] as $readable) {
            self::assertStringNotContainsString($readable, $stored, 'The secret is readable in the database.');
        }
        self::assertSame(self::SECRET, self::settings()->get(self::NAME));

        $appSecret = $_SERVER['APP_SECRET'];
        self::assertIsString($appSecret);
        self::useAppSecret('another-secret-of-the-application');
        self::assertUnreadable('With another APP_SECRET the secret was not refused.');
        self::useAppSecret($appSecret);
        self::assertSame(self::SECRET, self::settings()->get(self::NAME));

        $sealed = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsString($sealed);
        $middle = intdiv(strlen($sealed), 2);
        $damaged = substr_replace($sealed, $sealed[$middle] === 'A' ? 'B' : 'A', $middle, 1);
        self::connection()->update('core__setting', ['value' => json_encode($damaged, JSON_THROW_ON_ERROR)], ['name' => self::NAME]);
        self::assertUnreadable('The damaged value was not refused.');
    }

    private static function assertUnreadable(string $message): void
    {
        $refusal = null;
        try {
            self::settings()->get(self::NAME);
        } catch (SecretUnreadableException $caught) {
            $refusal = $caught;
        }
        self::assertNotNull($refusal, $message);
    }

    private static function useAppSecret(string $secret): void
    {
        self::ensureKernelShutdown();
        self::setEnvironment('APP_SECRET', $secret);
    }

    private static function stored(): string
    {
        $value = self::connection()->fetchOne('SELECT value FROM core__setting WHERE name = ?', [self::NAME]);
        self::assertIsString($value);

        return $value;
    }

    private static function settings(): Settings
    {
        $settings = self::getContainer()->get(Settings::class);
        self::assertInstanceOf(Settings::class, $settings);

        return $settings;
    }
}
