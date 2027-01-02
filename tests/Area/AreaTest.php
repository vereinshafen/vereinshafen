<?php

namespace Vereinshafen\Tests\Area;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class AreaTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testROLE_01_CreatesArea(): void
    {
        $client = self::administratorClient();

        $form = $client->request('GET', '/settings/areas')->selectButton('Anlegen')->form();
        $client->submit($form, ['area[name]' => 'Jugend']);

        $area = self::findArea('Jugend');
        self::assertNotNull($area);
        self::assertFalse($area->isArchived());
        self::assertResponseRedirects(self::pageOf($area));
        $crawler = $client->request('GET', '/settings/areas');
        self::assertSame('Jugend', trim($crawler->filter(self::linkTo($area))->text()));
    }

    public function testROLE_01_RenamesArea(): void
    {
        $client = self::administratorClient();
        $area = self::createArea('Jugend');

        self::submitAreaForm($client, self::pageOf($area), ['area[name]' => 'Jugendabteilung']);

        self::assertResponseRedirects(self::pageOf($area));
        $crawler = $client->followRedirect();
        self::assertSame('Jugendabteilung', $crawler->filter('#area_name')->attr('value'));
        self::assertNull(self::findArea('Jugend'));
        self::assertNotNull(self::findArea('Jugendabteilung'));
    }

    public function testROLE_01_ArchivesAndTakesBack(): void
    {
        $client = self::administratorClient();
        $area = self::createArea('Winterfest');
        self::createArea('Sommerfest');

        self::submitAreaForm($client, self::pageOf($area), ['area[archived]' => true]);

        self::assertResponseRedirects(self::pageOf($area));
        self::assertTrue(self::findArea('Winterfest')?->isArchived());
        $crawler = $client->request('GET', '/settings/areas');
        self::assertStringContainsString('archiviert', self::rowOf($crawler, $area)->text());
        self::assertStringNotContainsString('archiviert', self::rowOf($crawler, self::findArea('Sommerfest'))->text());

        self::submitAreaForm($client, self::pageOf($area), ['area[archived]' => false]);

        self::assertResponseRedirects(self::pageOf($area));
        self::assertFalse(self::findArea('Winterfest')?->isArchived());
        $crawler = $client->request('GET', '/settings/areas');
        self::assertStringNotContainsString('archiviert', self::rowOf($crawler, $area)->text());
    }

    public function testROLE_01_ArchivedSwitchHint(): void
    {
        $client = self::administratorClient();
        $area = self::createArea('Jugend');

        $crawler = $client->request('GET', self::pageOf($area));

        self::assertResponseIsSuccessful();
        $described = (string) $crawler->filter('#area_archived')->attr('aria-describedby');
        self::assertNotSame('', $described);
        $hints = array_map(
            static fn (string $id): string => trim($crawler->filter('#' . $id)->text('')),
            explode(' ', $described)
        );
        self::assertContains(
            'Ein archivierter Bereich steht nicht mehr zur Auswahl. Was zu ihm gehört, bleibt erhalten.',
            $hints
        );
    }

    /**
     * Each case: a closure that prepares the page and gives its address, and the button of its form.
     *
     * @return array<string, array{Closure(): string, string}>
     */
    public static function areaForms(): array
    {
        return [
            'creating' => [static fn (): string => '/settings/areas', 'Anlegen'],
            'renaming' => [static fn (): string => self::pageOf(self::createArea('Jugend')), 'Speichern']
        ];
    }

    /**
     * @param Closure(): string $page
     */
    #[DataProvider('areaForms')]
    public function testROLE_01_NameRequired(Closure $page, string $button): void
    {
        $client = self::administratorClient();
        $address = $page();
        $before = self::areaNames();

        $form = $client->request('GET', $address)->selectButton($button)->form();
        $crawler = $client->submit($form, ['area[name]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('.is-invalid'));
        self::assertNotSame('', trim($crawler->filter('#area_name.is-invalid ~ .invalid-feedback')->text('')));
        self::assertSame($before, self::areaNames());
    }

    public function testROLE_01_NameTakenRefused(): void
    {
        $client = self::administratorClient();
        self::createArea('Verein');

        $form = $client->request('GET', '/settings/areas')->selectButton('Anlegen')->form();
        $client->submit($form, ['area[name]' => 'Verein']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('#area_name.is-invalid ~ .invalid-feedback', 'Diesen Bereich gibt es schon.');
        self::assertSame(['Verein'], self::areaNames());
    }

    public function testROLE_01_PagesNeedRight(): void
    {
        $client = self::clientWithoutUser();
        $area = self::createArea('Jugend');
        $user = self::createUser('kassenwart@example.org', false, self::PASSWORD);
        self::createRole('Einstellungen', ['app.settings', 'app.users'], $user);
        $client->loginUser($user);

        $client->request('GET', '/settings/areas');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', self::pageOf($area));
        self::assertResponseStatusCodeSame(403);

        $holder = self::createUser('bereiche@example.org', false, self::PASSWORD);
        self::createRole('Bereiche', ['app.areas'], $holder);
        $client->loginUser($holder);

        $client->request('GET', '/settings/areas');
        self::assertResponseIsSuccessful();
        $client->request('GET', self::pageOf($area));
        self::assertResponseIsSuccessful();
    }

    private static function pageOf(Area $area): string
    {
        return '/settings/areas/' . $area->getId();
    }

    private static function linkTo(Area $area): string
    {
        return 'a[href="' . self::pageOf($area) . '"]';
    }

    /**
     * The line of the list that links to the area.
     */
    private static function rowOf(Crawler $crawler, ?Area $area): Crawler
    {
        self::assertNotNull($area);
        $row = $crawler->filter(self::linkTo($area))->closest('tr, li');
        self::assertNotNull($row, 'The link to the area stands in no line of the list.');

        return $row;
    }

    /**
     * Sends the form of the page of an area with "Speichern"; true and false tick and untick a checkbox.
     *
     * @param array<string, string|bool> $values
     */
    private static function submitAreaForm(KernelBrowser $client, string $page, array $values): void
    {
        $client->request('GET', $page);
        $client->submitForm('Speichern', $values);
    }

    private static function findArea(string $name): ?Area
    {
        return self::entityManager()->getRepository(Area::class)->findOneBy(['name' => $name]);
    }

    /**
     * @return list<string> the names of the stored areas, by name
     */
    private static function areaNames(): array
    {
        $areas = self::entityManager()->getRepository(Area::class)->findBy([], ['name' => 'ASC']);

        return array_map(static fn (Area $area): string => $area->getName(), $areas);
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager;
    }
}
