<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;

final class PasswordChangeTest extends WebTestCase
{
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';

    #[Test]
    public function AUTH_04_ChangesOwnPassword(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);
        $other = self::newClient();
        $other->loginUser($admin, AdminFixture::FIREWALL);
        self::assertTrue(LoginForm::isLoggedIn($other), 'The second session is not logged in to begin with.');

        self::submitChange($client, [
            'current_password' => AdminFixture::PASSWORD,
            'new_password[first]' => self::NEW_PASSWORD,
            'new_password[second]' => self::NEW_PASSWORD,
        ]);
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertRouteSame('core_dashboard');

        self::assertTrue(LoginForm::isLoggedIn($client), 'The session that changed the password was logged out.');
        self::assertFalse(LoginForm::isLoggedIn($other), 'Another session of the administrator survived the change.');
        self::assertTrue(self::logsIn(self::newClient(), self::NEW_PASSWORD), 'The new password does not log in.');
        self::assertFalse(self::logsIn(self::newClient(), AdminFixture::PASSWORD), 'The old password still logs in.');
    }

    /** @param array<string, string> $values */
    #[Test]
    #[DataProvider('invalidInput')]
    public function AUTH_04_InvalidInputIsRefused(array $values, string $field): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);

        $page = self::submitChange($client, $values);
        self::assertFalse($client->getResponse()->isRedirection(), 'The invalid input was accepted.');
        self::assertCount(
            1,
            $page->filter(\sprintf('[name="%s"].is-invalid', $field)),
            \sprintf('The error is not shown at the field %s.', $field),
        );

        self::assertTrue(self::logsIn(self::newClient(), AdminFixture::PASSWORD), 'The old password no longer logs in.');
        foreach (array_unique([$values['new_password[first]'], $values['new_password[second]']]) as $refused) {
            self::assertFalse(self::logsIn(self::newClient(), $refused), 'A refused new password logs in.');
        }
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalidInput(): iterable
    {
        yield 'wrong current password' => [[
            'current_password' => 'ein-falsches-Passwort',
            'new_password[first]' => self::NEW_PASSWORD,
            'new_password[second]' => self::NEW_PASSWORD,
        ], 'current_password'];
        yield 'new password under 12 characters' => [[
            'current_password' => AdminFixture::PASSWORD,
            'new_password[first]' => 'elf-Zeichen',
            'new_password[second]' => 'elf-Zeichen',
        ], 'new_password[first]'];
        yield 'two differing new passwords' => [[
            'current_password' => AdminFixture::PASSWORD,
            'new_password[first]' => self::NEW_PASSWORD,
            'new_password[second]' => self::NEW_PASSWORD.'-anders',
        ], 'new_password[first]'];
    }

    /** @param array<string, string> $values */
    private static function submitChange(KernelBrowser $client, array $values): Crawler
    {
        $page = $client->request('GET', '/system/password');
        self::assertResponseStatusCodeSame(200);

        return $client->submit($page->selectButton('Speichern')->form(), $values);
    }

    /** A client with its own cookies on the same kernel and database. */
    private static function newClient(): KernelBrowser
    {
        /** @var KernelBrowser $client */
        $client = self::getContainer()->get('test.client');

        return $client;
    }

    /** @phpstan-impure */
    private static function logsIn(KernelBrowser $client, string $password): bool
    {
        LoginForm::submit($client, AdminFixture::USERNAME, $password);

        return LoginForm::isLoggedIn($client);
    }
}
