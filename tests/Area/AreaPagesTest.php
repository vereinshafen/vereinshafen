<?php

namespace Vereinshafen\Core\Tests\Area;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;

final class AreaPagesTest extends WebTestCase
{
    #[Test]
    public function ROLE_01_ManagesAreasInTheInterface(): void
    {
        $client = self::createClient();
        AdminFixture::logIn($client);

        // Create.
        $page = $client->request('GET', '/system/areas/new');
        self::assertResponseStatusCodeSame(200);
        $client->submit($page->selectButton('Speichern')->form(), ['name' => 'Jugend']);
        self::assertResponseRedirects('/system/areas');
        self::assertSame('', self::listRow($client->followRedirect(), 'Jugend'), 'A new area is shown as archived.');
        $area = self::areaNamed($client, 'Jugend');

        // Rename.
        $edit = \sprintf('/system/areas/%d', $area->getId());
        $page = $client->request('GET', $edit);
        self::assertResponseStatusCodeSame(200);
        $client->submit($page->selectButton('Speichern')->form(), ['name' => 'Jugendabteilung']);
        self::assertResponseRedirects('/system/areas');
        $list = $client->followRedirect();
        self::assertCount(0, $list->filter('[data-list-row]')->reduce(
            static fn (Crawler $row): bool => str_contains($row->text(), 'Jugend') && !str_contains($row->text(), 'Jugendabteilung'),
        ), 'The old name is still listed.');
        self::listRow($list, 'Jugendabteilung');

        // Archive.
        $page = $client->request('GET', $edit);
        $client->submit($page->selectButton('Archivieren')->form());
        self::assertResponseRedirects();
        $client->request('GET', '/system/areas');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('archiviert', self::listRow($client->getCrawler(), 'Jugendabteilung'), 'The archived area carries no badge.');
        self::assertTrue(self::areaNamed($client, 'Jugendabteilung')->isArchived());

        // Restore.
        $page = $client->request('GET', $edit);
        $client->submit($page->selectButton('Wiederherstellen')->form());
        self::assertResponseRedirects();
        $client->request('GET', '/system/areas');
        self::assertSame('', self::listRow($client->getCrawler(), 'Jugendabteilung'), 'The restored area is still shown as archived.');
        self::assertFalse(self::areaNamed($client, 'Jugendabteilung')->isArchived());

        // A taken name, ignoring case, stands at the field.
        AccessFixture::area($client->getContainer(), 'Senioren');
        $page = $client->request('GET', '/system/areas/new');
        $answer = $client->submit($page->selectButton('Speichern')->form(), ['name' => 'senioren']);
        self::assertResponseStatusCodeSame(422);
        $input = $answer->filter('[name="name"]');
        self::assertCount(1, $input, 'The form is not shown again.');
        self::assertStringContainsString('is-invalid', (string) $input->attr('class'), 'The field name carries no error.');
        // Compared in PHP: MariaDB's collation ignores case, so a lookup of
        // 'senioren' would find 'Senioren'.
        $names = array_map(
            static fn (Area $area): string => $area->getName(),
            self::entityManager($client)->getRepository(Area::class)->findAll(),
        );
        self::assertEqualsCanonicalizing(['Jugendabteilung', 'Senioren'], $names, 'An area with a taken name was stored.');
    }

    /**
     * Finds the one list row with the name and returns its badge "archiviert",
     * or an empty string when the row has none.
     */
    private static function listRow(Crawler $list, string $name): string
    {
        $rows = $list->filter('[data-list-row]')->reduce(
            static fn (Crawler $row): bool => str_contains($row->text(), $name),
        );
        self::assertCount(1, $rows, \sprintf('The list does not show the area %s once.', $name));

        return str_contains($rows->text(), 'archiviert') ? 'archiviert' : '';
    }

    private static function areaNamed(KernelBrowser $client, string $name): Area
    {
        $area = self::entityManager($client)->getRepository(Area::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Area::class, $area, \sprintf('The area %s was not stored.', $name));

        return $area;
    }

    private static function entityManager(KernelBrowser $client): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager;
    }
}
