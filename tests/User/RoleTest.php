<?php

namespace Vereinshafen\Tests\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\Role;
use Vereinshafen\User\Entity\User;

final class RoleTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string NOTES = 'Notizen des Testmoduls sehen';

    public function testROLE_04_ModuleRightInForm(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $crawler = self::administratorClient()->request('GET', '/settings/roles');

        self::assertSame(
            ['Benutzer und Rollen verwalten', 'Einstellungen und Module verwalten', self::NOTES],
            self::rightLabels($crawler)
        );
    }

    public function testROLE_13_RightOfDisabledModuleNotOffered(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules();

        $crawler = self::administratorClient()->request('GET', '/settings/roles');

        self::assertContains('Benutzer und Rollen verwalten', self::rightLabels($crawler));
        self::assertNotContains(self::NOTES, self::rightLabels($crawler));
    }

    public function testROLE_13_SavedRoleKeepsRightOfDisabledModule(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules();
        $client = self::administratorClient();
        $role = self::createRole('Notizen', ['app.users', 'fixture.notes']);

        self::submitRoleForm($client, self::pageOf($role), 'Notizen und mehr', []);

        self::assertResponseRedirects(self::pageOf($role));
        $stored = self::findRole('Notizen und mehr');
        self::assertNotNull($stored);
        self::assertSame(['fixture.notes'], $stored->getRights());
        self::enableModules('fixture');
        $crawler = $client->request('GET', self::pageOf($role));
        self::assertSame(['fixture.notes'], self::tickedRights($crawler));
    }

    public function testROLE_05_CreatesRole(): void
    {
        $client = self::administratorClient();

        self::submitRoleForm($client, '/settings/roles', 'Kassenprüfung', ['app.users', 'app.settings']);

        $role = self::findRole('Kassenprüfung');
        self::assertNotNull($role);
        self::assertResponseRedirects(self::pageOf($role));
        self::assertEqualsCanonicalizing(['app.users', 'app.settings'], $role->getRights());
        $crawler = $client->request('GET', '/settings/roles');
        self::assertSame('Kassenprüfung', trim($crawler->filter(self::linkTo($role))->text()));
    }

    public function testROLE_05_ChangesRole(): void
    {
        $client = self::administratorClient();
        $role = self::createRole('Kasse', ['app.users']);

        self::submitRoleForm($client, self::pageOf($role), 'Kassenprüfung', ['app.settings']);

        self::assertResponseRedirects(self::pageOf($role));
        $crawler = $client->followRedirect();
        self::assertSame('Kassenprüfung', $crawler->filter('#role_name')->attr('value'));
        self::assertSame(['app.settings'], self::tickedRights($crawler));
    }

    public function testROLE_05_NameTakenRefused(): void
    {
        $client = self::administratorClient();
        self::createRole('Vorstand', ['app.users']);

        self::submitRoleForm($client, '/settings/roles', 'Vorstand', ['app.settings']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('#role_name.is-invalid ~ .invalid-feedback', 'Diese Rolle gibt es schon.');
        self::assertSame(1, self::entityManager()->getRepository(Role::class)->count([]));
    }

    public function testROLE_05_PagesNeedRight(): void
    {
        $client = self::clientWithoutUser();
        $user = self::createUser('kassenwart@example.org', false, self::PASSWORD);
        $role = self::createRole('Einstellungen', ['app.settings'], $user);
        $client->loginUser($user);

        $client->request('GET', '/settings/roles');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', self::pageOf($role));
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', self::pageOf($role) . '/delete');
        self::assertResponseStatusCodeSame(403);

        self::assertNotNull(self::findRole('Einstellungen'));
    }

    public function testROLE_07_DeleteNamesHoldersAndEndsGrants(): void
    {
        $client = self::administratorClient();
        $kassenwart = self::createUser('kassenwart@example.org', false, self::PASSWORD);
        $schatzmeister = self::createUser('schatzmeister@example.org', false, self::PASSWORD);
        $role = self::createRole('Kasse', ['app.users'], $kassenwart, $schatzmeister);
        $crawler = $client->request('GET', self::pageOf($role));
        $delete = $crawler->filter('form[action="' . self::pageOf($role) . '/delete"]');
        self::assertStringContainsString('2 Benutzer', $delete->closest('.modal')?->text() ?? '');

        $client->submit($delete->form());

        self::assertResponseRedirects();
        self::assertNull(self::findRole('Kasse'));
        $users = self::entityManager()->getRepository(User::class);
        self::assertNotNull($users->find($kassenwart->getId()));
        self::assertNotNull($users->find($schatzmeister->getId()));
        $client->getCookieJar()->expire('PHPSESSID');
        $client->loginUser($kassenwart);
        $client->request('GET', '/users');
        self::assertResponseStatusCodeSame(403);
    }

    public function testROLE_15_WarningAtSettingsRight(): void
    {
        $crawler = self::administratorClient()->request('GET', '/settings/roles');

        self::assertSame(
            'Wer Module hochladen darf, kann auf dem Server alles tun.',
            self::helpOf($crawler, 'Einstellungen und Module verwalten')
        );
        self::assertNull(self::helpOf($crawler, 'Benutzer und Rollen verwalten'));
    }

    private static function pageOf(Role $role): string
    {
        return '/settings/roles/' . $role->getId();
    }

    private static function linkTo(Role $role): string
    {
        return 'a[href="' . self::pageOf($role) . '"]';
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager;
    }

    private static function findRole(string $name): ?Role
    {
        return self::entityManager()->getRepository(Role::class)->findOneBy(['name' => $name]);
    }

    /**
     * Sends the form "role" of the page with this name and exactly these rights ticked: on /settings/roles it
     * creates a role, on the page of a role it changes it.
     *
     * @param list<string> $rights names of the rights
     */
    private static function submitRoleForm(KernelBrowser $client, string $page, string $name, array $rights): void
    {
        $form = $client->request('GET', $page)->filter('form[name="role"]')->form();
        $values = $form->getPhpValues();
        $values['role']['name'] = $name;
        $values['role']['rights'] = $rights;
        $client->request($form->getMethod(), $form->getUri(), $values);
    }

    /**
     * The checkboxes of the rights in the form "role".
     */
    private static function rightBoxes(Crawler $crawler): Crawler
    {
        return $crawler->filter('form[name="role"] input[type="checkbox"][name="role[rights][]"]');
    }

    /**
     * @return list<string> the labels of the rights in the form "role", in their order
     */
    private static function rightLabels(Crawler $crawler): array
    {
        return self::rightBoxes($crawler)->each(
            static fn (Crawler $box): string => trim($crawler->filter('label[for="' . $box->attr('id') . '"]')->text())
        );
    }

    /**
     * @return list<string> the names of the ticked rights in the form "role"
     */
    private static function tickedRights(Crawler $crawler): array
    {
        return array_values(self::rightBoxes($crawler)->filter('[checked]')->extract(['value']));
    }

    /**
     * The help below the checkbox of the right with this label, or null when it has none.
     */
    private static function helpOf(Crawler $crawler, string $label): ?string
    {
        $labels = $crawler->filter('form[name="role"] label')->reduce(
            static fn (Crawler $element): bool => trim($element->text()) === $label
        );
        self::assertCount(1, $labels, $label);
        $box = $crawler->filter('#' . $labels->attr('for'));
        $help = $box->attr('aria-describedby');

        return $help === null ? null : trim($crawler->filter('#' . $help)->text());
    }
}
