<?php

namespace Vereinshafen\Core\Tests\Role;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

final class RolePagesTest extends WebTestCase
{
    #[Test]
    public function ROLE_02_RegisteredRightsAppearInRoleForm(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);

        $page = $client->request('GET', '/system/roles/new');
        self::assertResponseStatusCodeSame(200);

        /** @var RightRegistry $registry */
        $registry = $client->getContainer()->get(RightRegistry::class);
        // The rights of the core are left out of the form until phase 17.
        $registered = array_map(static fn($right): string => $right->key, array_filter($registry->all(), static fn($right): bool => $right->domain() !== 'core'));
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
        $found = [];
        foreach ($form->all() as $name => $field) {
            if (!$field instanceof ChoiceFormField || $field->getType() !== 'checkbox' || !str_starts_with($name, 'rights[')) {
                continue;
            }
            $value = $field->availableOptionValues()[0] ?? null;
            if (in_array($value, $rightKeys, true)) {
                $field->tick();
                $found[] = $value;
            } else {
                $field->untick();
            }
        }
        sort($found);
        $expected = $rightKeys;
        sort($expected);
        self::assertSame($expected, $found, 'The form has no checkbox for a chosen right.');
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
