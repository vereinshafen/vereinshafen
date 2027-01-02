<?php

namespace Vereinshafen\Tests\User;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class PasswordChangeTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string NEW_PASSWORD = 'neues-passwort-des-tests';

    public function testIAM_06_ChangesOwnPassword(): void
    {
        $client = self::userClient();
        self::getContainer()->get('cache.rate_limiter')->clear();

        self::changePassword($client, self::PASSWORD);
        self::assertResponseRedirects('/');

        self::assertLogsIn($client, self::PASSWORD, false);
        self::assertLogsIn($client, self::NEW_PASSWORD, true);
    }

    public function testIAM_06_WrongCurrentPasswordRefused(): void
    {
        $client = self::userClient();
        self::getContainer()->get('cache.rate_limiter')->clear();

        self::changePassword($client, 'falsches-passwort');

        self::assertResponseStatusCodeSame(422);
        $wrongCurrent = self::getContainer()
            ->get(TranslatorInterface::class)
            ->trans('user.password.wrong_current', [], 'validators', 'de');
        self::assertSelectorTextSame('#change_password_current ~ .invalid-feedback', $wrongCurrent);
        self::assertLogsIn($client, self::PASSWORD, true);
    }

    public function testSEC_12_DifferentPasswordsRefused(): void
    {
        $client = self::userClient();
        self::getContainer()->get('cache.rate_limiter')->clear();
        $crawler = $client->request('GET', '/password');
        $form = $crawler->filter('form[name="change_password"]');
        self::assertCount(3, $form->filter('input[type="password"]'));
        self::assertCount(1, $form->filter('#change_password_current'));
        self::assertCount(1, $form->filter('#change_password_password_first'));
        self::assertCount(1, $form->filter('#change_password_password_second'));

        $client->submit($form->selectButton('Passwort speichern')->form(), [
            'change_password[current]' => self::PASSWORD,
            'change_password[password][first]' => self::NEW_PASSWORD,
            'change_password[password][second]' => 'anderes-passwort-des-tests'
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame(
            '#change_password_password_first ~ .invalid-feedback',
            'Die beiden Passwörter stimmen nicht überein.'
        );
        self::assertLogsIn($client, self::PASSWORD, true);
    }

    private static function changePassword(KernelBrowser $client, string $current): void
    {
        $form = $client->request('GET', '/password')->selectButton('Passwort speichern')->form();
        $client->submit($form, [
            'change_password[current]' => $current,
            'change_password[password][first]' => self::NEW_PASSWORD,
            'change_password[password][second]' => self::NEW_PASSWORD
        ]);
    }

    /**
     * Logs in as user@example.org in a new session and checks whether the password is taken.
     */
    private static function assertLogsIn(KernelBrowser $client, string $password, bool $expected): void
    {
        $client->getCookieJar()->expire('PHPSESSID');
        $form = $client->request('GET', '/login')->selectButton('Anmelden')->form();
        $client->submit($form, ['_username' => 'user@example.org', '_password' => $password]);
        self::assertResponseRedirects($expected ? '/' : '/login');
    }
}
