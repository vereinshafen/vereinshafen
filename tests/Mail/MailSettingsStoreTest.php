<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;

final class MailSettingsStoreTest extends KernelTestCase
{
    #[Test]
    public function MAIL_01_PasswordIsKeptUntilReplaced(): void
    {
        $store = self::getContainer()->get(MailSettingsStore::class);
        self::assertInstanceOf(MailSettingsStore::class, $store);

        $store->save(self::settings('alt.example.org', 'verein', 'erstes'), false);
        self::assertEquals(self::settings('alt.example.org', 'verein', 'erstes'), $store->load());

        $store->save(self::settings('neu.example.org', 'verein', ''), true);
        self::assertEquals(self::settings('neu.example.org', 'verein', 'erstes'), $store->load(), 'The password was not kept.');

        $store->save(self::settings('neu.example.org', 'verein', 'zweites'), false);
        self::assertSame('zweites', $store->load()?->password, 'The password was not replaced.');

        $store->save(self::settings('neu.example.org', '', ''), true);
        self::assertEquals(self::settings('neu.example.org', '', ''), $store->load(), 'The password is there without a user name.');
        $store->save(self::settings('neu.example.org', 'verein', ''), true);
        self::assertSame('', $store->load()?->password, 'The password came back with the user name.');
    }

    private static function settings(string $host, string $user, string $password): MailSettings
    {
        return new MailSettings($host, 587, MailEncryption::StartTls, $user, $password, 'verein@example.org', 'Segelverein');
    }
}
