<?php

namespace Vereinshafen\Tests\User;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\Mail\Mailpit;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;
use Vereinshafen\User\PasswordMailer;

final class PasswordLinkTest extends WebTestCase
{
    use LoggedIn;
    use Mailpit;
    use ModulesDirectory;

    private const string EMAIL = 'kassenwart@example.org';
    private const string NEW_PASSWORD = 'neues-passwort-des-tests';

    public function testMAIL_18_LinkWithoutRequest(): void
    {
        self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);

        self::getContainer()->get(PasswordMailer::class)->sendForgotten($user);

        self::assertStringStartsWith(self::appUrl() . '/password/new', self::linkInNewestMailTo(self::EMAIL));
    }

    public function testMAIL_18_LinkStartsWithAppUrl(): void
    {
        $client = self::client();
        $client->setServerParameter('HTTP_HOST', 'other.example');
        $client->setServerParameter('HTTP_ORIGIN', 'http://other.example');
        self::createUser(self::EMAIL, false, self::PASSWORD);

        self::requestLink($client, self::EMAIL);

        self::assertStringStartsWith(self::appUrl() . '/password/new', self::linkInNewestMailTo(self::EMAIL));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function invalidLinks(): array
    {
        return [
            'without a link' => [false],
            'with a tampered link' => [true]
        ];
    }

    #[DataProvider('invalidLinks')]
    public function testSEC_10_PageOnlyWithValidLink(bool $withTamperedLink): void
    {
        $client = self::client();
        $path = '/password/new';
        if ($withTamperedLink) {
            $user = self::createUser(self::EMAIL, false, self::PASSWORD);
            $path = self::tampered(self::pathOf(self::createdLink($user)));
        }

        $client->request('GET', $path);

        self::assertLinkInvalid($client);
    }

    public function testSEC_10_LinkDoesNotLogIn(): void
    {
        $client = self::client();
        $path = self::pathOf(self::createdLink(self::createUser(self::EMAIL, false, self::PASSWORD)));

        $client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[name="new_password"]');

        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testSEC_10_LinkEndsWithNewPassword(): void
    {
        $client = self::client();
        $path = self::pathOf(self::createdLink(self::createUser(self::EMAIL, false, self::PASSWORD)));
        self::setNewPassword($client, $path);
        self::assertResponseRedirects('/login');

        $client->request('GET', $path);

        self::assertLinkInvalid($client);
    }

    public function testSEC_10_LinkEndsWithNewEmail(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        $path = self::pathOf(self::createdLink($user));
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->find(User::class, $user->getId())?->setEmail('schatzmeister@example.org');
        $entityManager->flush();

        $client->request('GET', $path);

        self::assertLinkInvalid($client);
    }

    public function testSEC_12_DifferentPasswordsRefused(): void
    {
        $client = self::client();
        $path = self::pathOf(self::createdLink(self::createUser(self::EMAIL, false, self::PASSWORD)));
        $crawler = $client->request('GET', $path);
        self::assertSelectorTextContains('label[for="new_password_password_first"]', 'Neues Passwort');
        self::assertSelectorTextContains('label[for="new_password_password_second"]', 'Neues Passwort wiederholen');

        $client->submit($crawler->filter('form[name="new_password"]')->form(), [
            'new_password[password][first]' => self::NEW_PASSWORD,
            'new_password[password][second]' => 'anderes-passwort-des-tests'
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame(
            '#new_password_password_first ~ .invalid-feedback',
            'Die beiden Passwörter stimmen nicht überein.'
        );
        $form = $client->request('GET', '/login')->selectButton('Anmelden')->form();
        $client->submit($form, ['_username' => self::EMAIL, '_password' => self::PASSWORD]);
        self::assertResponseRedirects('/');
    }

    public function testIAM_02_LinkForForgottenPassword(): void
    {
        $client = self::client();
        self::createUser(self::EMAIL, false, self::PASSWORD);

        $before = time();
        self::requestLink($client, self::EMAIL);
        $after = time();

        $link = self::linkInNewestMailTo(self::EMAIL);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        self::assertArrayHasKey('expires', $query);
        self::assertGreaterThanOrEqual($before + 3600, (int) $query['expires']);
        self::assertLessThanOrEqual($after + 3600, (int) $query['expires']);

        self::setNewPassword($client, self::pathOf($link));
        self::assertResponseRedirects('/login');

        $form = $client->request('GET', '/login')->selectButton('Anmelden')->form();
        $client->submit($form, ['_username' => self::EMAIL, '_password' => self::NEW_PASSWORD]);
        self::assertResponseRedirects('/');
    }

    public function testIAM_02_NoLinkForLockedUser(): void
    {
        $client = self::client();
        self::createLockedUser(self::EMAIL);

        self::requestLink($client, self::EMAIL);

        self::assertResponseRedirects('/login');
        self::assertSame([], self::mailsTo(self::EMAIL));
    }

    /**
     * Whether the user of the address is locked; null: no user has it.
     *
     * @return array<string, array{?bool}>
     */
    public static function addresses(): array
    {
        return [
            'address of a user' => [false],
            'unknown address' => [null],
            'locked user' => [true]
        ];
    }

    #[DataProvider('addresses')]
    public function testIAM_02_SameAnswerForEveryAddress(?bool $locked): void
    {
        $client = self::client();
        if ($locked === false) {
            self::createUser(self::EMAIL, false, self::PASSWORD);
        }
        if ($locked === true) {
            self::createLockedUser(self::EMAIL);
        }
        if ($locked === null) {
            // Without any user /login leads to the setup, so another user keeps the login page open.
            self::createUser('anderer@example.org', false, self::PASSWORD);
        }

        self::requestLink($client, self::EMAIL);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', self::text('user.password.forgotten_sent'));
    }

    public function testMAIL_05_FiveLinksInFifteenMinutes(): void
    {
        $client = self::client();
        self::createUser(self::EMAIL, false, self::PASSWORD);

        $answers = [];
        for ($request = 1; $request <= 6; ++$request) {
            self::requestLink($client, self::EMAIL);
            $location = $client->getResponse()->headers->get('Location');
            $message = $client->followRedirect()->filter('.alert')->text('');
            $answers[] = [$location, $message];
        }

        self::assertCount(5, self::mailsTo(self::EMAIL));
        self::assertSame($answers[0], $answers[5]);
    }

    /**
     * A logged-out client with no user, no mail in Mailpit, Mailpit as the mail server and no counted attempt.
     */
    private static function client(): KernelBrowser
    {
        $client = self::clientWithoutUser();
        self::getContainer()->get('cache.rate_limiter')->clear();
        self::clearMailpit();
        self::sendThroughMailpit();

        return $client;
    }

    private static function createLockedUser(string $email): User
    {
        $user = self::createUser($email, false, self::PASSWORD);
        $user->setLocked(true);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $user;
    }

    private static function requestLink(KernelBrowser $client, string $email): void
    {
        $form = $client->request('GET', '/password/forgotten')->filter('form[name="forgotten_password"]')->form();
        $client->submit($form, ['forgotten_password[email]' => $email]);
    }

    private static function setNewPassword(KernelBrowser $client, string $path): void
    {
        $form = $client->request('GET', $path)->filter('form[name="new_password"]')->form();
        $client->submit($form, [
            'new_password[password][first]' => self::NEW_PASSWORD,
            'new_password[password][second]' => self::NEW_PASSWORD
        ]);
    }

    private static function createdLink(User $user): string
    {
        return self::getContainer()->get('app.password_link_handler')
            ->createLoginLink($user, Request::create(self::appUrl()), PasswordMailer::FORGOTTEN_LIFETIME)
            ->getUrl();
    }

    /**
     * Path and query of a link, so that the client stays on its own host.
     */
    private static function pathOf(string $link): string
    {
        return parse_url($link, PHP_URL_PATH) . '?' . parse_url($link, PHP_URL_QUERY);
    }

    /**
     * The link valid one hour longer than it was signed for.
     */
    private static function tampered(string $path): string
    {
        [$route, $queryString] = explode('?', $path, 2);
        parse_str($queryString, $query);
        self::assertArrayHasKey('expires', $query);
        $query['expires'] = (string) ((int) $query['expires'] + 3600);

        return $route . '?' . http_build_query($query);
    }

    private static function assertLinkInvalid(KernelBrowser $client): void
    {
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', self::text('user.password.link_invalid'));
        self::assertSelectorNotExists('form[name="new_password"]');
    }

    private static function appUrl(): string
    {
        $appUrl = getenv('APP_URL');
        self::assertIsString($appUrl, 'APP_URL is not set in the environment.');

        return $appUrl;
    }

    private static function text(string $key): string
    {
        return self::getContainer()->get(TranslatorInterface::class)->trans($key, [], 'messages', 'de');
    }
}
