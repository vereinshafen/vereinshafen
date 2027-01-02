<?php

namespace Vereinshafen\Tests\User;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\Mail\Mailpit;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;

final class UserAdministrationTest extends WebTestCase
{
    use LoggedIn;
    use Mailpit;
    use ModulesDirectory;

    private const string EMAIL = 'kassenwart@example.org';
    private const string NEW_PASSWORD = 'neues-passwort-des-tests';
    private const string TOO_LONG = 'Diese Zeichenkette ist zu lang. Sie sollte höchstens 255 Zeichen haben.';

    public function testIAM_08_ListShowsUsers(): void
    {
        $client = self::client();
        $kassenwart = self::createUser(self::EMAIL, false, self::PASSWORD);
        $schatzmeister = self::createUser('schatzmeister@example.org', false, self::PASSWORD);

        $crawler = $client->request('GET', '/users');

        self::assertResponseIsSuccessful();
        self::assertCount(1, self::rowOf($crawler, 'Administrator'));
        self::assertSame(self::EMAIL, $crawler->filter(self::linkTo($kassenwart))->text());
        self::assertSame('schatzmeister@example.org', $crawler->filter(self::linkTo($schatzmeister))->text());
    }

    public function testIAM_08_CreatesUser(): void
    {
        $client = self::client();

        self::submitUserForm($client, '/users', self::EMAIL);

        self::assertResponseRedirects();
        $user = self::findUser(self::EMAIL);
        self::assertNotNull($user);
        $crawler = $client->request('GET', '/users');
        self::assertSame(self::EMAIL, $crawler->filter(self::linkTo($user))->text());
    }

    public function testIAM_08_ChangesEmail(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);

        self::submitUserForm($client, self::pageOf($user), 'schatzmeister@example.org');

        self::assertResponseRedirects();
        self::assertSame('schatzmeister@example.org', self::findUserById($user)?->getEmail());
    }

    public function testIAM_08_DeletesUser(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);

        self::submitAction($client, $user, 'delete', 'Löschen');

        self::assertResponseRedirects();
        $crawler = $client->request('GET', '/users');
        self::assertCount(0, $crawler->filter(self::linkTo($user)));
        self::assertLogsIn($client, self::EMAIL, self::PASSWORD, false);
    }

    public function testIAM_08_PagesNeedRight(): void
    {
        $client = self::userClient();
        $other = self::createUser(self::EMAIL, false, self::PASSWORD);
        $router = self::getContainer()->get(RouterInterface::class);

        $requests = 0;
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($route->getPath() !== '/users' && !str_starts_with($route->getPath(), '/users/')) {
                continue;
            }
            $parameters = array_fill_keys($route->compile()->getPathVariables(), $other->getId());
            foreach ($route->getMethods() ?: ['GET'] as $method) {
                $client->request($method, $router->generate($name, $parameters));
                self::assertResponseStatusCodeSame(403, $method . ' ' . $route->getPath());
                ++$requests;
            }
        }
        self::assertGreaterThan(0, $requests);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function creatingAndChanging(): array
    {
        return [
            'creating' => [false],
            'changing' => [true]
        ];
    }

    #[DataProvider('creatingAndChanging')]
    public function testIAM_08_EmailLongerThan255Refused(bool $changing): void
    {
        $client = self::client();
        $user = $changing ? self::createUser(self::EMAIL, false, self::PASSWORD) : null;

        self::submitUserForm($client, $user !== null ? self::pageOf($user) : '/users', self::tooLongEmail());

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#user_email.is-invalid');
        self::assertSelectorTextSame('#user_email ~ .invalid-feedback', self::TOO_LONG);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertSame($changing ? 2 : 1, $entityManager->getRepository(User::class)->count([]));
        if ($user !== null) {
            self::assertSame(self::EMAIL, self::findUserById($user)?->getEmail());
        }
    }

    public function testIAM_08_RefusedChangeShowsStoredEmail(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);

        self::submitUserForm($client, self::pageOf($user), self::tooLongEmail());

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('h1', self::EMAIL);
        self::assertSelectorTextContains('#delete-user .modal-body', self::EMAIL);
        self::assertSelectorTextNotContains('#delete-user .modal-body', self::tooLongEmail());
        self::assertInputValueSame('user[email]', self::tooLongEmail());
    }

    #[DataProvider('creatingAndChanging')]
    public function testIAM_04_EmailOnlyOnceWithoutCase(bool $changing): void
    {
        $client = self::client();
        self::createUser(self::EMAIL, false, self::PASSWORD);
        $other = $changing ? self::createUser('schatzmeister@example.org', false, self::PASSWORD) : null;

        self::submitUserForm($client, $other !== null ? self::pageOf($other) : '/users', 'Kassenwart@Example.ORG');

        self::assertResponseStatusCodeSame(422);
        $taken = self::getContainer()
            ->get(TranslatorInterface::class)
            ->trans('user.email.taken', [], 'validators', 'de');
        self::assertSelectorTextSame('#user_email ~ .invalid-feedback', $taken);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertSame($changing ? 3 : 2, $entityManager->getRepository(User::class)->count([]));
        if ($other !== null) {
            self::assertSame('schatzmeister@example.org', self::findUserById($other)?->getEmail());
        }
    }

    public function testIAM_07_OthersCannotChangeAdministrator(): void
    {
        $client = self::clientWithoutUser();
        $user = self::createUser('user@example.org', false, self::PASSWORD);
        self::createRole('Benutzerverwaltung', ['app.users'], $user);
        $client->loginUser($user);
        $administrator = self::createUser('admin@example.org', true, self::PASSWORD);
        $client->request('GET', '/users');
        self::assertResponseIsSuccessful('A role gives user@example.org the right app.users.');

        $client->request('GET', self::pageOf($administrator));
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', self::pageOf($administrator), ['user' => ['email' => 'anders@example.org']]);
        self::assertResponseStatusCodeSame(403);

        self::assertSame('admin@example.org', self::findUserById($administrator)?->getEmail());
    }

    public function testIAM_07_AdministratorInListWithoutLink(): void
    {
        $client = self::client();
        $administrator = self::administrator();
        $kassenwart = self::createUser(self::EMAIL, false, self::PASSWORD);

        $crawler = $client->request('GET', '/users');

        self::assertResponseIsSuccessful();
        $row = self::rowOf($crawler, 'Administrator');
        self::assertCount(1, $row);
        self::assertCount(0, $row->filter('a'));
        self::assertCount(0, $crawler->filter(self::linkTo($administrator)));
        self::assertSame(self::EMAIL, $crawler->filter(self::linkTo($kassenwart))->text());
    }

    public function testIAM_01_InvitationSetsPassword(): void
    {
        $client = self::client();
        self::submitUserForm($client, '/users', self::EMAIL);
        self::assertResponseRedirects();
        $user = self::findUser(self::EMAIL);
        self::assertNotNull($user);

        self::submitAction($client, $user, 'invitation', 'Einladung senden');
        self::assertResponseRedirects();

        $client->getCookieJar()->expire('PHPSESSID');
        $form = $client->request('GET', self::pathOf(self::linkInNewestMailTo(self::EMAIL)))
            ->selectButton('Passwort speichern')
            ->form();
        $client->submit($form, [
            'new_password[password][first]' => self::NEW_PASSWORD,
            'new_password[password][second]' => self::NEW_PASSWORD
        ]);
        self::assertResponseRedirects('/login');
        self::assertLogsIn($client, self::EMAIL, self::NEW_PASSWORD, true);
    }

    public function testIAM_01_InvitationValidSevenDays(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);

        $before = time();
        self::submitAction($client, $user, 'invitation', 'Einladung senden');
        $after = time();

        parse_str((string) parse_url(self::linkInNewestMailTo(self::EMAIL), PHP_URL_QUERY), $query);
        self::assertArrayHasKey('expires', $query);
        self::assertGreaterThanOrEqual($before + 7 * 24 * 3600, (int) $query['expires']);
        self::assertLessThanOrEqual($after + 7 * 24 * 3600, (int) $query['expires']);
    }

    public function testIAM_03_LocksAndUnlocksOnPage(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);

        self::submitAction($client, $user, 'lock', null);
        self::assertResponseRedirects();
        self::assertLogsIn($client, self::EMAIL, self::PASSWORD, false);

        $client->getCookieJar()->expire('PHPSESSID');
        $client->loginUser(self::administrator());
        self::submitAction($client, $user, 'unlock', null);
        self::assertResponseRedirects();
        self::assertLogsIn($client, self::EMAIL, self::PASSWORD, true);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function actions(): array
    {
        return [
            'invitation' => ['invitation'],
            'lock' => ['lock'],
            'delete' => ['delete']
        ];
    }

    #[DataProvider('actions')]
    public function testIAM_07_AdministratorPageAndActionsRefused(string $action): void
    {
        $client = self::client();
        $administrator = self::administrator();
        $other = self::createUser(self::EMAIL, false, self::PASSWORD);
        $token = self::actionForm($client, $other, $action)->getValues()['_token'] ?? null;

        $client->request('GET', self::pageOf($administrator));
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', self::pageOf($administrator), ['user' => ['email' => 'anders@example.org']]);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', self::pageOf($administrator) . '/' . $action, ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testROLE_03_GrantsSeveralRoles(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        $kasse = self::createRole('Kasse', ['app.users']);
        self::createRole('Mitglieder', ['app.users']);
        $vorstand = self::createRole('Vorstand', ['app.settings']);

        self::addGrant($client, $user, $kasse);
        self::assertResponseRedirects(self::pageOf($user));
        self::addGrant($client, $user, $vorstand);

        self::assertResponseRedirects(self::pageOf($user));
        $crawler = $client->followRedirect();
        self::assertSelectorExists('.alert-success');
        self::assertCount(0, $crawler->filter('form .alert-success'), 'The message does not stand at the top.');
        self::assertSame([['Kasse', 'Überall'], ['Vorstand', 'Überall']], self::grantLines($crawler));
    }

    public function testROLE_03_RevokesRole(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        self::createRole('Kasse', ['app.users'], $user);
        self::createRole('Vorstand', ['app.settings'], $user);

        $line = self::grantLineRows($client->request('GET', self::pageOf($user)))->eq(0);
        self::assertSame('Kasse', $line->filter('td')->first()->text());
        $client->submit($line->selectButton('Entfernen')->form());

        self::assertResponseRedirects(self::pageOf($user));
        $crawler = $client->followRedirect();
        self::assertSame([['Vorstand', 'Überall']], self::grantLines($crawler));
        $client->getCookieJar()->expire('PHPSESSID');
        $client->loginUser($user);
        $client->request('GET', '/users');
        self::assertResponseStatusCodeSame(403);
    }

    public function testROLE_17_LinePerGrant(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        $kasse = self::createRole('Kasse', ['app.users'], $user);
        $vorstand = self::createRole('Vorstand', ['app.settings']);
        self::grantRole($kasse, $user, self::createArea('Jugend'));
        self::grantRole($vorstand, $user, self::createArea('Sommerfest', true));

        $crawler = $client->request('GET', self::pageOf($user));

        $table = self::rolesCard($crawler)->filter('table');
        self::assertSame(['Rolle', 'Bereich', 'Aktion'], $table->filter('thead th')->extract(['_text']));
        self::assertSame('Aktion', $table->filter('thead th.visually-hidden, thead th .visually-hidden')->text());
        self::assertSame(
            [['Kasse', 'Überall'], ['Kasse', 'Jugend'], ['Vorstand', 'Sommerfest [archiviert]']],
            self::grantLines($crawler)
        );
    }

    public function testROLE_17_NoHeadWithoutGrant(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        self::createRole('Kasse', ['app.users']);

        $crawler = $client->request('GET', self::pageOf($user));

        $card = self::rolesCard($crawler);
        self::assertCount(0, $card->filter('table'));
        self::assertCount(0, $card->filter('th'));
    }

    public function testROLE_17_NothingChosenAtFirst(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        self::createRole('Kasse', ['app.users']);
        self::createRole('Vorstand', ['app.settings']);
        self::createArea('Jugend');

        $crawler = $client->request('GET', self::pageOf($user));

        $roleOptions = $crawler->filter('select[name="role_grant[role]"] option');
        self::assertSame(['', 'Bitte wählen'], [$roleOptions->first()->attr('value'), $roleOptions->first()->text()]);
        $areaOptions = $crawler->filter('select[name="role_grant[area]"] option');
        self::assertSame('Überall', $areaOptions->first()->text());
        $form = $crawler->selectButton('Hinzufügen')->form();
        self::assertSame('', $form->getValues()['role_grant[role]']);
        self::assertSame($areaOptions->first()->attr('value'), $form->getValues()['role_grant[area]']);
    }

    public function testROLE_17_RoleRequired(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        self::createRole('Kasse', ['app.users']);

        $client->request('GET', self::pageOf($user));
        $client->submitForm('Hinzufügen', ['role_grant[role]' => '', 'role_grant[area]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('#role_grant_role.is-invalid ~ .invalid-feedback', 'Bitte wähle eine Rolle.');
        self::assertCount(0, self::grantLines($client->request('GET', self::pageOf($user))));
    }

    public function testROLE_17_WithoutRoleOnlyHint(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);

        $crawler = $client->request('GET', self::pageOf($user));

        $card = self::rolesCard($crawler);
        self::assertCount(1, $card->filter('a[href="/settings/roles"]'));
        self::assertCount(0, $card->filter('form, select, input'));
        self::assertCount(0, $crawler->selectButton('Hinzufügen'));
    }

    public function testROLE_17_ChoicesWithoutArchivedAreas(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        self::createRole('Kasse', ['app.users']);
        self::createArea('Jugend');
        self::createArea('Sommerfest', true);

        $crawler = $client->request('GET', self::pageOf($user));

        $options = $crawler->filter('select[name="role_grant[area]"] option');
        self::assertSame(['Überall', 'Jugend'], $options->each(static fn (Crawler $option): string => $option->text()));
    }

    public function testROLE_17_SameRoleInSeveralAreas(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        $kasse = self::createRole('Kasse', ['app.users']);
        $jugend = self::createArea('Jugend');
        $sommerfest = self::createArea('Sommerfest');

        foreach ([null, $jugend, $sommerfest] as $area) {
            self::addGrant($client, $user, $kasse, $area);
            self::assertResponseRedirects(self::pageOf($user));
        }

        self::assertSame(
            [['Kasse', 'Überall'], ['Kasse', 'Jugend'], ['Kasse', 'Sommerfest']],
            self::grantLines($client->followRedirect())
        );
    }

    /**
     * @return array<string, array{?string}> the name of the area of the grant; null for everywhere
     */
    public static function grantScopes(): array
    {
        return [
            'everywhere' => [null],
            'Jugend' => ['Jugend']
        ];
    }

    #[DataProvider('grantScopes')]
    public function testROLE_17_SameGrantTwiceRefused(?string $areaName): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        $kasse = self::createRole('Kasse', ['app.users']);
        $area = $areaName !== null ? self::createArea($areaName) : null;
        self::grantRole($kasse, $user, $area);

        self::addGrant($client, $user, $kasse, $area);

        self::assertResponseStatusCodeSame(422);
        $crawler = $client->getCrawler();
        self::assertSame(
            ['Diese Rolle ist für diesen Bereich schon vergeben.'],
            $crawler
                ->filter('form[name="role_grant"] > .alert-danger:first-child')
                ->each(static fn (Crawler $alert): string => trim($alert->text()))
        );
        self::assertCount(0, $crawler->filter('form[name="role_grant"] .is-invalid'));
        self::assertStringNotContainsString('Bitte prüfe die markierten Felder.', $crawler->text());
        self::assertCount(1, self::grantLines($client->request('GET', self::pageOf($user))));
    }

    public function testROLE_17_ArchivingKeepsGrants(): void
    {
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        $kasse = self::createRole('Kasse', ['app.users']);
        $jugend = self::createArea('Jugend');
        self::grantRole($kasse, $user, $jugend);

        $client->request('GET', '/settings/areas/' . $jugend->getId());
        $client->submitForm('Speichern', ['area[archived]' => true]);

        $crawler = $client->request('GET', self::pageOf($user));
        self::assertSame([['Kasse', 'Jugend [archiviert]']], self::grantLines($crawler));
    }

    public function testUI_27_DeleteUserReferredToRefused(): void
    {
        self::copyModule('places', 'places');
        self::enableModules('places');
        $client = self::client();
        $user = self::createUser(self::EMAIL, false, self::PASSWORD);
        $area = self::createArea('Winterfest');
        self::getContainer()->get(Connection::class)->insert(
            'places_place',
            ['name' => 'Glühweinstand', 'area_id' => $area->getId(), 'keeper_id' => $user->getId()]
        );

        self::submitAction($client, $user, 'delete', 'Löschen');

        self::assertResponseRedirects(self::pageOf($user));
        $client->followRedirect();
        self::assertSelectorTextContains(
            '.alert-danger',
            'kann nicht gelöscht werden, solange noch Einträge auf ihn verweisen.'
        );
        self::assertNotNull(self::findUserById($user));
    }

    /**
     * A client logged in as the administrator, with no mail in Mailpit, Mailpit as the mail server and no counted
     * login attempt.
     */
    private static function client(): KernelBrowser
    {
        $client = self::administratorClient();
        self::getContainer()->get('cache.rate_limiter')->clear();
        self::clearMailpit();

        return $client;
    }

    private static function administrator(): User
    {
        $administrator = self::findUser('admin@example.org');
        self::assertNotNull($administrator);

        return $administrator;
    }

    private static function findUser(string $email): ?User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    private static function findUserById(User $user): ?User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(User::class, $user->getId());
    }

    private static function pageOf(User $user): string
    {
        return '/users/' . $user->getId();
    }

    private static function linkTo(User $user): string
    {
        return 'a[href="' . self::pageOf($user) . '"]';
    }

    /**
     * The rows of the list whose first cell shows the name.
     */
    private static function rowOf(Crawler $list, string $name): Crawler
    {
        return $list
            ->filter('tbody tr')
            ->reduce(static fn (Crawler $row): bool => $row->filter('td')->first()->text() === $name);
    }

    /**
     * A valid address of 256 characters.
     */
    private static function tooLongEmail(): string
    {
        return str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.'
            . str_repeat('d', 59) . '.org';
    }

    /**
     * Sends the form "user" of the page: on /users it creates a user, on the page of a user it changes the address.
     */
    private static function submitUserForm(KernelBrowser $client, string $page, string $email): void
    {
        $button = $page === '/users' ? 'Anlegen' : 'Speichern';
        $form = $client->request('GET', $page)->filter('form[name="user"]')->selectButton($button)->form();
        $client->submit($form, ['user[email]' => $email]);
    }

    /**
     * The form of the page of the user that sends the action (invitation, lock, unlock, delete).
     */
    private static function actionForm(KernelBrowser $client, User $user, string $action): Form
    {
        $crawler = $client->request('GET', self::pageOf($user));

        return $crawler->filter('form[action="' . self::pageOf($user) . '/' . $action . '"]')->form();
    }

    /**
     * @param ?string $button its text; null for the lock switch, which has no button
     */
    private static function submitAction(KernelBrowser $client, User $user, string $action, ?string $button): void
    {
        if ($button === null) {
            $client->submit(self::actionForm($client, $user, $action));

            return;
        }
        $client->submit($client->request('GET', self::pageOf($user))->selectButton($button)->form());
    }

    /**
     * Adds the role to the user with "Hinzufügen" on the page of the user.
     *
     * @param ?Area $area null for "Überall"
     */
    private static function addGrant(KernelBrowser $client, User $user, Role $role, ?Area $area = null): void
    {
        $values = [
            'role_grant[role]' => (string) $role->getId(),
            'role_grant[area]' => $area !== null ? (string) $area->getId() : ''
        ];
        $client->request('GET', self::pageOf($user));
        $client->submitForm('Hinzufügen', $values);
    }

    /**
     * The lines of the card "Rollen": the table rows with a button "Entfernen".
     */
    private static function grantLineRows(Crawler $crawler): Crawler
    {
        return $crawler
            ->filter('tr')
            ->reduce(static fn (Crawler $row): bool => $row->selectButton('Entfernen')->count() === 1);
    }

    /**
     * The badge of an archived area follows its name in brackets: "Jugend [archiviert]".
     *
     * @return list<array{string, string}> role and "Überall" or the area of every line of the card "Rollen"
     */
    private static function grantLines(Crawler $crawler): array
    {
        return self::grantLineRows($crawler)->each(static function (Crawler $row): array {
            $cells = $row->filter('td');
            $area = $cells->eq(1)->text();
            $badge = $cells->eq(1)->filter('.badge');
            if ($badge->count() === 1) {
                $name = trim(substr($area, 0, -strlen($badge->text())));
                $area = $name . ' [' . $badge->text() . ']';
            }

            return [$cells->eq(0)->text(), $area];
        });
    }

    /**
     * The card "Rollen" of the page of a user.
     */
    private static function rolesCard(Crawler $crawler): Crawler
    {
        $card = $crawler
            ->filter('.card')
            ->reduce(static fn (Crawler $card): bool => $card->filter('.card-title')->text('') === 'Rollen');
        self::assertCount(1, $card);

        return $card;
    }

    /**
     * Logs in with the login form in a new session and checks whether it is accepted.
     */
    private static function assertLogsIn(KernelBrowser $client, string $email, string $password, bool $expected): void
    {
        $client->getCookieJar()->expire('PHPSESSID');
        $form = $client->request('GET', '/login')->selectButton('Anmelden')->form();
        $client->submit($form, ['_username' => $email, '_password' => $password]);
        self::assertResponseRedirects($expected ? '/' : '/login');
    }

    /**
     * Path and query of a link, so that the client stays on its own host.
     */
    private static function pathOf(string $link): string
    {
        return parse_url($link, PHP_URL_PATH) . '?' . parse_url($link, PHP_URL_QUERY);
    }
}
