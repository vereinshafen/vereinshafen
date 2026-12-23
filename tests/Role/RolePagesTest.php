<?php

namespace Vereinshafen\Core\Tests\Role;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\ORM\EntityManagerInterface;
use DOMElement;
use DOMNode;
use DOMText;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestRightProvider;
use Vereinshafen\Members\MembersModule;

final class RolePagesTest extends ModuleTestCase
{
    private const string GRANT = 'core.roles.grant';

    #[Test]
    public function ROLE_02_RegisteredRightsAppearInRoleForm(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);

        $page = $client->request('GET', '/system/roles/new');
        self::assertResponseStatusCodeSame(200);

        /** @var RightRegistry $registry */
        $registry = $client->getContainer()->get(RightRegistry::class);
        $registered = array_map(static fn($right): string => $right->key, $registry->all());
        self::assertContains(TestRightProvider::READ, $registered, 'The test rights are not registered.');

        $shown = $page->filter('input[type="checkbox"][name="rights[]"]')->each(
            static fn(Crawler $box): string => (string) $box->attr('value')
        );
        sort($shown);
        sort($registered);
        self::assertSame($registered, $shown, 'The form does not show one checkbox per registered right.');

        self::assertSame('Testdaten lesen', self::label($page, TestRightProvider::READ));
        self::assertSame('Testdaten verwalten', self::label($page, TestRightProvider::MANAGE));
    }

    #[Test]
    public function ROLE_03_ManagesRolesInTheInterface(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);

        // Create with one right.
        $page = $client->request('GET', '/system/roles/new');
        self::assertResponseStatusCodeSame(200);
        $form = $page->selectButton('Speichern')->form();
        $form['name'] = 'Kassenprüfung';
        self::chooseRights($form, [TestRightProvider::READ]);
        $client->submit($form);
        self::assertResponseRedirects('/system/roles');
        self::assertListed($client->followRedirect(), 'Kassenprüfung');

        $role = self::roleNamed($client, 'Kassenprüfung');
        self::assertSame([TestRightProvider::READ], $role->rightKeys());

        // Change name and rights on the edit page.
        $page = $client->request('GET', sprintf('/system/roles/%d', $role->getId()));
        self::assertResponseStatusCodeSame(200);
        self::assertNotNull(
            $page->filter(sprintf('input[type="checkbox"][value="%s"]', TestRightProvider::READ))->attr('checked'),
            'The edit page does not show the stored right.'
        );
        $form = $page->selectButton('Speichern')->form();
        $form['name'] = 'Kassenprüfung 2027';
        self::chooseRights($form, [TestRightProvider::MANAGE]);
        $client->submit($form);
        self::assertResponseRedirects('/system/roles');
        self::assertListed($client->followRedirect(), 'Kassenprüfung 2027');

        $changed = self::roleNamed($client, 'Kassenprüfung 2027');
        self::assertSame($role->getId(), $changed->getId());
        self::assertSame([TestRightProvider::MANAGE], $changed->rightKeys());
    }

    #[Test]
    public function ROLE_07_RoleNamesGrantableRoles(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);
        $container = $client->getContainer();
        $kasse = AccessFixture::role($container, 'Kasse', [TestRightProvider::MANAGE]);
        $festteam = AccessFixture::role($container, 'Festteam', [TestRightProvider::READ]);

        // A selection of roles.
        $page = $client->request('GET', '/system/roles/new');
        self::assertResponseStatusCodeSame(200);
        $form = $page->selectButton('Speichern')->form();
        $form['name'] = 'Vorstand';
        self::chooseRights($form, [self::GRANT, TestRightProvider::MANAGE]);
        self::grantsAllBox($form)->untick();
        self::chooseBoxes($form, 'grantable', [(string) $kasse->getId()]);
        $client->submit($form);
        self::assertResponseRedirects('/system/roles');
        $role = self::roleNamed($client, 'Vorstand');
        self::assertFalse($role->grantsAll());
        self::assertSame(['Kasse'], self::grantableNames($role));

        // Shown again, the role itself among the choices; it may name itself.
        $page = $client->request('GET', sprintf('/system/roles/%d', $role->getId()));
        self::assertResponseStatusCodeSame(200);
        self::assertNotNull(self::grantableBox($page, (int) $kasse->getId())->attr('checked'), 'The edit page does not show the stored selection.');
        self::assertNull(self::grantableBox($page, (int) $festteam->getId())->attr('checked'));
        self::assertNull(self::grantableBox($page, (int) $role->getId())->attr('checked'));
        $form = $page->selectButton('Speichern')->form();
        self::chooseBoxes($form, 'grantable', [(string) $kasse->getId(), (string) $role->getId()]);
        $client->submit($form);
        self::assertResponseRedirects('/system/roles');
        self::assertSame(['Kasse', 'Vorstand'], self::grantableNames(self::roleNamed($client, 'Vorstand')));

        // "Alle Rollen".
        $page = $client->request('GET', sprintf('/system/roles/%d', $role->getId()));
        $form = $page->selectButton('Speichern')->form();
        self::grantsAllBox($form)->tick();
        $client->submit($form);
        self::assertResponseRedirects('/system/roles');
        self::assertTrue(self::roleNamed($client, 'Vorstand')->grantsAll());
        $page = $client->request('GET', sprintf('/system/roles/%d', $role->getId()));
        self::assertNotNull($page->filter('input[type="checkbox"][name="grants_all"]')->attr('checked'), 'The edit page does not show "Alle Rollen".');

        // Without the right the selection is cleared.
        $form = $page->selectButton('Speichern')->form();
        self::chooseRights($form, [TestRightProvider::MANAGE]);
        self::grantsAllBox($form)->tick();
        self::chooseBoxes($form, 'grantable', [(string) $kasse->getId()]);
        $client->submit($form);
        self::assertResponseRedirects('/system/roles');
        $cleared = self::roleNamed($client, 'Vorstand');
        self::assertSame([TestRightProvider::MANAGE], $cleared->rightKeys());
        self::assertFalse($cleared->grantsAll(), '"Alle Rollen" stayed without the right "Rollen vergeben".');
        self::assertSame([], self::grantableNames($cleared), 'The selection stayed without the right "Rollen vergeben".');
    }

    #[Test]
    public function ROLE_08_CoreRightsInRoleForm(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);

        $page = $client->request('GET', '/system/roles/new');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Rollen vergeben', self::label($page, self::GRANT));
        self::assertSame('Rollen und Bereiche pflegen', self::label($page, 'core.roles.manage'));
        self::assertSame('E-Mail verwalten', self::label($page, 'core.mail.manage'));
        self::assertSame('Module und Schalter verwalten', self::label($page, 'core.modules.manage'));
    }

    #[Test]
    public function SEC_02_StrongRightsCarryAWarning(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);
        $page = $client->request('GET', '/system/roles/new');
        self::assertResponseStatusCodeSame(200);

        $strong = [CoreRights::MODULES_MANAGE, CoreRights::ROLES_MANAGE, CoreRights::BACKUP, CoreRights::MAIL_MANAGE];
        $texts = self::textAtRights($page);
        foreach ($strong as $right) {
            self::assertArrayHasKey($right, $texts, sprintf('The form has no checkbox for %s.', $right));
        }

        // The warning is what the four strong rights say alike.
        $warning = null;
        foreach ($strong as $right) {
            $warning = $warning === null ? $texts[$right] : array_values(array_intersect($warning, $texts[$right]));
        }
        self::assertNotEmpty($warning, 'The four strong rights carry no common warning.');

        foreach ($texts as $right => $sentences) {
            if (in_array($right, $strong, true)) {
                continue;
            }
            self::assertSame([], array_values(array_intersect($warning, $sentences)), sprintf('The right %s carries the warning.', $right));
        }
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MEM_17_EditingMembersCarriesTheWarning(): void
    {
        // The right to edit members comes with the members module.
        self::install(['members']);
        $client = self::createClient();
        $migrations = $client->getContainer()->get(MigrationRunner::class);
        self::assertInstanceOf(MigrationRunner::class, $migrations);
        $migrations->migrate('members');
        AdminFixture::logIn($client);
        $page = $client->request('GET', '/system/roles/new');
        self::assertResponseStatusCodeSame(200);

        $texts = self::textAtRights($page);
        self::assertArrayHasKey(MembersModule::WRITE, $texts, 'The form has no checkbox for "Mitglieder bearbeiten".');
        $warning = null;
        foreach ([CoreRights::MODULES_MANAGE, CoreRights::ROLES_MANAGE, CoreRights::BACKUP, CoreRights::MAIL_MANAGE] as $right) {
            self::assertArrayHasKey($right, $texts, sprintf('The form has no checkbox for %s.', $right));
            $warning = $warning === null ? $texts[$right] : array_values(array_intersect($warning, $texts[$right]));
        }
        self::assertNotEmpty($warning, 'The four strong rights carry no common warning.');

        self::assertSame($warning, array_values(array_intersect($warning, $texts[MembersModule::WRITE])), 'The right "Mitglieder bearbeiten" does not carry the full-control warning.');
    }

    /**
     * The sentences the form shows at each right: those of the text nodes from its checkbox up to the next right's checkbox.
     *
     * @return array<string, list<string>> right key => sentences
     */
    private static function textAtRights(Crawler $page): array
    {
        $boxes = $page->filter('input[type="checkbox"][name="rights[]"]');
        self::assertGreaterThan(0, $boxes->count(), 'The form has no rights.');
        $container = $boxes->getNode(0)?->parentNode;
        while ($container !== null && (new Crawler($container))->filter('input[type="checkbox"][name="rights[]"]')->count() < $boxes->count()) {
            $container = $container->parentNode;
        }
        self::assertNotNull($container, 'The rights stand in no common element.');

        $texts = [];
        $current = null;
        $walk = static function (DOMNode $node) use (&$walk, &$texts, &$current): void {
            if ($node instanceof DOMElement && $node->tagName === 'input' && $node->getAttribute('name') === 'rights[]') {
                $current = $node->getAttribute('value');
                $texts[$current] = [];
            } elseif ($node instanceof DOMText && $current !== null) {
                $text = trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
                foreach (preg_split('/(?<=[.!?])\s+/u', $text) ?: [] as $sentence) {
                    if (trim($sentence) !== '') {
                        $texts[$current][] = trim($sentence);
                    }
                }
            }
            foreach ($node->childNodes as $child) {
                $walk($child);
            }
        };
        $walk($container);

        return $texts;
    }

    private static function grantsAllBox(Form $form): ChoiceFormField
    {
        self::assertTrue($form->has('grants_all'), 'The form has no field "Alle Rollen".');
        $field = $form->get('grants_all');
        self::assertInstanceOf(ChoiceFormField::class, $field);

        return $field;
    }

    private static function grantableBox(Crawler $page, int $roleId): Crawler
    {
        $box = $page->filter(sprintf('input[type="checkbox"][name="grantable[]"][value="%d"]', $roleId));
        self::assertCount(1, $box, sprintf('The form offers the role %d not once to be granted.', $roleId));

        return $box;
    }

    /** @return list<string> */
    private static function grantableNames(Role $role): array
    {
        return array_map(static fn(Role $grantable): string => $grantable->getName(), $role->grantableRoles());
    }

    /** The text of the label of the checkbox for the right. */
    private static function label(Crawler $page, string $rightKey): string
    {
        $box = $page->filter(sprintf('input[type="checkbox"][name="rights[]"][value="%s"]', $rightKey));
        self::assertCount(1, $box, sprintf('No checkbox for %s.', $rightKey));
        $label = $page->filter(sprintf('label[for="%s"]', (string) $box->attr('id')));
        self::assertCount(1, $label, sprintf('The checkbox for %s has no label.', $rightKey));

        return trim($label->text());
    }

    /**
     * Ticks the checkboxes of the given rights and unticks all others.
     *
     * @param list<string> $rightKeys
     */
    private static function chooseRights(Form $form, array $rightKeys): void
    {
        self::chooseBoxes($form, 'rights', $rightKeys);
    }

    /**
     * Ticks the checkboxes of the list field with the given values and unticks all others.
     *
     * @param list<string> $values
     */
    private static function chooseBoxes(Form $form, string $list, array $values): void
    {
        $found = [];
        foreach ($form->all() as $name => $field) {
            if (!$field instanceof ChoiceFormField || $field->getType() !== 'checkbox' || !str_starts_with($name, $list . '[')) {
                continue;
            }
            $value = $field->availableOptionValues()[0] ?? null;
            if (in_array($value, $values, true)) {
                $field->tick();
                $found[] = $value;
            } else {
                $field->untick();
            }
        }
        sort($found);
        $expected = $values;
        sort($expected);
        self::assertSame($expected, $found, sprintf('The form has no checkbox of "%s" for a chosen value.', $list));
    }

    private static function assertListed(Crawler $list, string $name): void
    {
        $rows = $list->filter('[data-list-row]')->reduce(
            static fn(Crawler $row): bool => str_contains($row->text(), $name)
        );
        self::assertCount(1, $rows, sprintf('The list does not show the role %s once.', $name));
    }

    private static function roleNamed(KernelBrowser $client, string $name): Role
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $role = $entityManager->getRepository(Role::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Role::class, $role, sprintf('The role %s was not stored.', $name));

        return $role;
    }
}
