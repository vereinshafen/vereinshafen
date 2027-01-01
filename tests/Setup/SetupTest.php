<?php

namespace Vereinshafen\Tests\Setup;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Vereinshafen\Settings\Settings;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Repository\UserRepository;

final class SetupTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string TOO_SHORT = 'Das Passwort muss mindestens 10 Zeichen haben.';

    public function testSEC_11_SetupPasswordLength(): void
    {
        $client = self::clientWithoutUser();
        $client->request('GET', '/setup');
        self::assertSelectorTextContains('#setup_password_help', 'Mindestens 10 Zeichen.');

        $crawler = $client->submit(self::setupForm($client), self::setupValues(password: 'neunZeich'));

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('.is-invalid'));
        self::assertCount(1, $crawler->filter('#setup_password.is-invalid'));
        self::assertSelectorTextSame('#setup_password ~ .invalid-feedback', self::TOO_SHORT);
        self::assertNull(self::users()->administrator());

        $client->submit(self::setupForm($client), self::setupValues(password: 'zehnZeiche'));

        self::assertResponseRedirects('/');
    }

    public function testOPS_04_LoginLeadsToSetupWithoutUser(): void
    {
        $client = self::clientWithoutUser();

        $client->request('GET', '/login');

        self::assertResponseRedirects('/setup');
    }

    public function testOPS_04_SetupCreatesAdministrator(): void
    {
        $client = self::clientWithoutUser();
        self::getContainer()->get(Connection::class)->createQueryBuilder()->delete('setting')->executeStatement();

        $client->submit(
            self::setupForm($client),
            self::setupValues(clubName: 'SV Einrichtung', email: 'Vorstand@Example.org', password: 'geheim-und-lang')
        );

        self::assertResponseRedirects('/');
        $administrator = self::users()->administrator();
        self::assertNotNull($administrator);
        self::assertSame('vorstand@example.org', $administrator->getEmail());
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($administrator, 'geheim-und-lang'));
        self::assertSame('SV Einrichtung', self::getContainer()->get(Settings::class)->get('app.club_name'));
    }

    public function testOPS_04_SetupClosedOnceUserExists(): void
    {
        $client = self::clientWithoutUser();
        $form = self::setupForm($client);
        self::createUser('vorhanden@example.org', true, 'schon-vorhanden');

        $client->request('GET', '/setup');
        self::assertResponseRedirects('/login');
        $client->submit($form, self::setupValues(email: 'zweiter@example.org'));
        self::assertResponseRedirects('/login');

        self::assertCount(1, self::users()->findAll());
    }

    public function testOPS_04_SetupLogsAdministratorIn(): void
    {
        $client = self::clientWithoutUser();
        $client->submit(self::setupForm($client), self::setupValues());

        $crawler = $client->followRedirect();

        self::assertResponseIsSuccessful();
        $userMenu = $crawler->selectLink('Abmelden')->closest('.dropdown');
        self::assertNotNull($userMenu, 'The page has no user menu with "Abmelden".');
        self::assertStringContainsString('Administrator', $userMenu->text());
    }

    private static function setupForm(KernelBrowser $client): Form
    {
        return $client->request('GET', '/setup')->selectButton('Einrichten')->form();
    }

    /**
     * @return array<string, string>
     */
    private static function setupValues(
        string $clubName = 'SV Einrichtung',
        string $email = 'vorstand@example.org',
        string $password = 'geheim-und-lang'
    ): array {
        return ['setup[club_name]' => $clubName, 'setup[email]' => $email, 'setup[password]' => $password];
    }

    private static function users(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }
}
