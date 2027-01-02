<?php

namespace Vereinshafen\Tests\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;

final class LoginTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string EMAIL = 'kassenwart@example.org';
    private const string RIGHT_PASSWORD = 'richtiges-passwort';

    public function testAUTH_01_LogsIn(): void
    {
        $client = self::clientWithKassenwart();

        self::logIn($client, self::RIGHT_PASSWORD);

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testAUTH_01_WrongPasswordRefused(): void
    {
        $client = self::clientWithKassenwart();

        self::logIn($client, 'falsches-passwort');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::securityText('Invalid credentials.'));
        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testAUTH_02_RepeatedWrongPasswordsSlowedDown(): void
    {
        $client = self::clientWithKassenwart();
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            self::logIn($client, 'falsches-passwort');
            self::assertResponseRedirects('/login');
        }

        self::logIn($client, self::RIGHT_PASSWORD);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        $sentence = self::securityText(
            'Too many failed login attempts, please try again in %minutes% minute.',
            ['%minutes%' => 1]
        );
        self::assertSelectorTextContains('.alert-danger', $sentence);
        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testIAM_03_LockedUserCannotLogIn(): void
    {
        $client = self::clientWithKassenwart();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getRepository(User::class)->findOneBy(['email' => self::EMAIL])?->setLocked(true);
        $entityManager->flush();

        self::logIn($client, self::RIGHT_PASSWORD);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', self::securityText('user.locked'));
        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testAUTH_01_LogsOut(): void
    {
        $client = self::administratorClient();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $client->clickLink('Abmelden');

        self::assertResponseRedirects('/login');
        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    /**
     * A logged-out client, with the user kassenwart@example.org stored and no login attempt counted.
     */
    private static function clientWithKassenwart(): KernelBrowser
    {
        $client = self::clientWithoutUser();
        self::getContainer()->get('cache.rate_limiter')->clear();
        self::createUser(self::EMAIL, false, self::RIGHT_PASSWORD);

        return $client;
    }

    private static function logIn(KernelBrowser $client, string $password): void
    {
        $form = $client->request('GET', '/login')->selectButton('Anmelden')->form();
        $client->submit($form, ['_username' => self::EMAIL, '_password' => $password]);
    }

    /**
     * @param array<string, int> $parameters
     */
    private static function securityText(string $message, array $parameters = []): string
    {
        return self::getContainer()->get(TranslatorInterface::class)->trans($message, $parameters, 'security', 'de');
    }
}
