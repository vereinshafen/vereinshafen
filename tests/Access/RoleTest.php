<?php

namespace Vereinshafen\Tests\Access;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Access\Model\Right;
use Vereinshafen\Access\Rights;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;

final class RoleTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string NOTES = 'Notizen des Testmoduls sehen';

    private const string EVERYWHERE_ONLY = 'Wirkt nur mit dem Bereich „Überall“.';

    private const string GRANTING = 'Die Rolle vergibst du auf der Seite eines Benutzers, für alle Bereiche '
        . '(„Überall“) oder nur für einen.';

    public function testROLE_04_ModuleRightInForm(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $crawler = self::administratorClient()->request('GET', '/settings/roles');

        self::assertSame(
            [self::NOTES, 'Benutzer und Rollen verwalten', 'Bereiche verwalten', 'Einstellungen und Module verwalten'],
            self::rightLabels($crawler)
        );
    }

    public function testROLE_16_RightsInGroupsByPriority(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $crawler = self::administratorClient()->request('GET', '/settings/roles');

        self::assertSame(
            [
                ['Testmodul', [self::NOTES]],
                [
                    'Verwaltung',
                    ['Benutzer und Rollen verwalten', 'Bereiche verwalten', 'Einstellungen und Module verwalten']
                ]
            ],
            self::rightGroups($crawler)
        );
    }

    public function testROLE_16_NameRequiredGroupsNot(): void
    {
        $crawler = self::administratorClient()->request('GET', '/settings/roles');

        self::assertSame(['Name'], $crawler->filter('form[name="role"] .required')->extract(['_text']));
        self::assertGreaterThan(0, $crawler->filter('form[name="role"] legend')->count());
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
        $delete = $crawler->selectButton('Löschen');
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
            ['Wer Module hochladen darf, kann auf dem Server alles tun.', self::EVERYWHERE_ONLY],
            self::helpLinesOf($crawler, 'Einstellungen und Module verwalten')
        );
        self::assertSame(
            [
                'Wer dieses Recht hat, kann sich jedes andere Recht geben, auch „Einstellungen und Module verwalten“.',
                self::EVERYWHERE_ONLY
            ],
            self::helpLinesOf($crawler, 'Benutzer und Rollen verwalten')
        );
    }

    public function testROLE_02_SentenceAtRightsWithoutArea(): void
    {
        self::copyModule('places', 'places');
        self::enableModules('places');

        $crawler = self::administratorClient()->request('GET', '/settings/roles');

        $translator = self::getContainer()->get(TranslatorInterface::class);
        $rights = self::getContainer()->get(Rights::class)->all();
        self::assertContains('places.view', array_map(static fn (Right $right): string => $right->name, $rights));
        foreach ($rights as $right) {
            $label = $right->label->trans($translator);
            if ($right->perArea) {
                self::assertStringNotContainsString(self::EVERYWHERE_ONLY, self::checkOf($crawler, $label)->text());
                continue;
            }
            $hint = $right->hint?->trans($translator);
            $lines = $hint === null ? [self::EVERYWHERE_ONLY] : [$hint, self::EVERYWHERE_ONLY];
            self::assertSame($lines, self::helpLinesOf($crawler, $label), $right->name);
        }
    }

    public function testROLE_02_SentenceAboveRights(): void
    {
        $client = self::administratorClient();
        $role = self::createRole('Kasse', ['app.users']);

        foreach (['/settings/roles', self::pageOf($role)] as $page) {
            $form = $client->request('GET', $page)->filter('form[name="role"]');
            $text = $form->text();
            $firstRight = self::rightLabels($form)[0];

            self::assertSame(1, substr_count($text, self::GRANTING), $page);
            self::assertLessThan(strpos($text, $firstRight), strpos($text, self::GRANTING), $page);
        }
    }

    public function testROLE_02_ModuleHintAsText(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $crawler = self::administratorClient()->request('GET', '/settings/roles');
        $lines = self::helpLinesOf($crawler, self::NOTES);

        self::assertSame(['Nur für die <b>Tests</b>.', self::EVERYWHERE_ONLY], $lines);
        self::assertCount(0, self::checkOf($crawler, self::NOTES)->filter('b'));
    }

    public function testUI_27_DeleteRoleReferredToRefused(): void
    {
        self::copyModule('places', 'places');
        self::enableModules('places');
        $client = self::administratorClient();
        $role = self::createRole('Platzwart', []);
        $connection = self::getContainer()->get(Connection::class);
        $connection->createQueryBuilder()->delete('places_place')->executeStatement();
        $area = self::createArea('Sommerfest');
        $connection->insert(
            'places_place',
            ['name' => 'Festzelt', 'area_id' => $area->getId(), 'keeper_role_id' => $role->getId()]
        );

        $crawler = $client->request('GET', self::pageOf($role));
        $client->submit($crawler->selectButton('Löschen')->form());

        self::assertResponseRedirects(self::pageOf($role));
        $client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'kann nicht gelöscht werden');
        self::assertNotNull(self::findRole('Platzwart'));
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
        $button = $page === '/settings/roles' ? 'Anlegen' : 'Speichern';
        $form = $client->request('GET', $page)->filter('form[name="role"]')->selectButton($button)->form();
        $offered = [];
        foreach ($form->all() as $field) {
            if (!$field instanceof ChoiceFormField || !str_starts_with($field->getName(), 'role[rights_')) {
                continue;
            }
            $right = $field->availableOptionValues()[0];
            $offered[] = $right;
            if (in_array($right, $rights, true)) {
                $field->tick();
            } else {
                $field->untick();
            }
        }
        self::assertSame([], array_values(array_diff($rights, $offered)), 'rights without a checkbox');
        $client->submit($form, ['role[name]' => $name]);
    }

    /**
     * The checkboxes of the rights in the form "role", of all group fields.
     */
    private static function rightBoxes(Crawler $crawler): Crawler
    {
        return $crawler->filter('form[name="role"] input[type="checkbox"][name^="role[rights_"]');
    }

    /**
     * The group fields of the form "role", in their order, each as its label and the labels of its rights.
     *
     * @return list<array{string, list<string>}>
     */
    private static function rightGroups(Crawler $crawler): array
    {
        $groups = [];
        foreach (array_unique(self::rightBoxes($crawler)->extract(['name'])) as $name) {
            $boxes = self::rightBoxes($crawler)->filter('[name="' . $name . '"]');
            $heading = trim($boxes->closest('fieldset')?->filter('legend')->first()->text() ?? '');
            $groups[] = [$heading, self::labelsOf($crawler, $boxes)];
        }

        return $groups;
    }

    /**
     * @return list<string> the labels of the rights in the form "role", in their order
     */
    private static function rightLabels(Crawler $crawler): array
    {
        return self::labelsOf($crawler, self::rightBoxes($crawler));
    }

    /**
     * @return list<string> the labels of these checkboxes, in their order
     */
    private static function labelsOf(Crawler $crawler, Crawler $boxes): array
    {
        return $boxes->each(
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
     * The lines of the help of the checkbox of the right with this label: the element its aria-describedby names,
     * which stands in the form-check of that checkbox, split at its line breaks.
     *
     * @return list<string>
     */
    private static function helpLinesOf(Crawler $crawler, string $label): array
    {
        $help = self::boxOf($crawler, $label)->attr('aria-describedby');
        self::assertNotNull($help, $label);
        $helpInCheck = self::checkOf($crawler, $label)->filter('#' . $help);
        self::assertCount(1, $helpInCheck, $label);
        $lines = [''];
        $helpNode = $helpInCheck->getNode(0);
        self::assertNotNull($helpNode, $label);
        foreach ($helpNode->childNodes as $node) {
            if ($node->nodeName === 'br') {
                $lines[] = '';
            } else {
                $lines[array_key_last($lines)] .= $node->textContent;
            }
        }

        return array_map(trim(...), $lines);
    }

    /**
     * The checkbox of the right with this label in the form "role".
     */
    private static function boxOf(Crawler $crawler, string $label): Crawler
    {
        $labels = $crawler->filter('form[name="role"] label')->reduce(
            static fn (Crawler $element): bool => trim($element->text()) === $label
        );
        self::assertCount(1, $labels, $label);

        return $crawler->filter('#' . $labels->attr('for'));
    }

    /**
     * The form-check of the checkbox of the right with this label: the checkbox, its label and its help.
     */
    private static function checkOf(Crawler $crawler, string $label): Crawler
    {
        $check = self::boxOf($crawler, $label)->closest('.form-check');
        self::assertNotNull($check, $label);

        return $check;
    }
}
