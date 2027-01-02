<?php

namespace Vereinshafen\Tests\Access;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;
use Vereinshafen\User\Entity\User;

/**
 * The records of the test module "places" belong to areas, and its right "places.view" holds per area.
 */
final class AreaAccessTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private Area $jugend;
    private Area $sommerfest;

    /** @var array<string, int> the ids of the places by their names */
    private array $places = [];

    public function testROLE_08_RecordOfOtherAreaRefused(): void
    {
        $client = $this->clientWithPlaces();
        $client->loginUser(self::holderOfView($this->jugend));

        $client->request('GET', $this->pageOf('Zeltlager'));
        self::assertResponseIsSuccessful();
        $client->request('GET', $this->pageOf('Festzelt'));
        self::assertResponseStatusCodeSame(403);
    }

    public function testROLE_08_ListOnlyOwnAreas(): void
    {
        $client = $this->clientWithPlaces();
        $client->loginUser(self::holderOfView($this->jugend));

        $crawler = $client->request('GET', '/');
        self::assertCount(1, $crawler->filter('aside a[href="/places"]'));
        $crawler = $client->request('GET', '/places');

        self::assertResponseIsSuccessful();
        self::assertSame(['Zeltlager'], self::listedPlaces($crawler));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function everywhere(): array
    {
        return [
            'role granted everywhere' => [false],
            'administrator' => [true]
        ];
    }

    #[DataProvider('everywhere')]
    public function testROLE_08_EverywhereSeesAll(bool $administrator): void
    {
        $client = $this->clientWithPlaces();
        $user = self::createUser('vorstand@example.org', $administrator, self::PASSWORD);
        if (!$administrator) {
            self::createRole('Orte', ['places.view'], $user);
        }
        $client->loginUser($user);

        $crawler = $client->request('GET', '/places');

        self::assertEqualsCanonicalizing(['Zeltlager', 'Festzelt'], self::listedPlaces($crawler));
        foreach (array_keys($this->places) as $place) {
            $client->request('GET', $this->pageOf($place));
            self::assertResponseIsSuccessful($place);
        }
    }

    public function testROLE_08_GrantsReadOncePerRequest(): void
    {
        $client = $this->clientWithPlaces();
        $user = self::holderOfView($this->jugend);
        self::grantRole(self::createRole('Fest', ['places.view']), $user, $this->sommerfest);
        $client->loginUser($user);

        $client->request('GET', '/places');

        self::assertResponseIsSuccessful();
        // The container of the request, before the test queries anything itself.
        $queries = self::getContainer()->get('doctrine.debug_data_holder')->getData()['default'] ?? [];
        $namesGrants = static fn (array $query): bool => str_contains($query['sql'], 'role_grant');
        self::assertCount(1, array_filter($queries, $namesGrants));
    }

    public function testROLE_14_ListShowsArchivedAreas(): void
    {
        $client = $this->clientWithPlaces();
        $winterfest = self::createArea('Winterfest 2026', true);
        $this->createPlace('Glühweinstand', $winterfest);
        $user = self::holderOfView($this->jugend);
        self::grantRole(self::createRole('Winterfest', ['places.view']), $user, $winterfest);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/places');

        self::assertEqualsCanonicalizing(['Zeltlager', 'Glühweinstand'], self::listedPlaces($crawler));
    }

    public function testROLE_14_FormOffersOnlyActiveAreas(): void
    {
        $client = $this->clientWithPlaces();
        $winterfest = self::createArea('Winterfest 2026', true);
        $user = self::holderOfView($this->jugend);
        self::grantRole(self::createRole('Winterfest', ['places.view']), $user, $winterfest);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/places/new');

        self::assertResponseIsSuccessful();
        $areas = $crawler
            ->filter('#place_area option')
            ->reduce(static fn (Crawler $option): bool => $option->attr('value') !== '');
        self::assertSame(['Jugend'], array_map(trim(...), $areas->extract(['_text'])));
    }

    public function testMOD_35_PlaceholderFirstWithOneArea(): void
    {
        $client = $this->clientWithPlaces();
        $client->loginUser(self::holderOfView($this->jugend));

        $crawler = $client->request('GET', '/places/new');

        self::assertResponseIsSuccessful();
        self::assertSame('Bereich', trim($crawler->filter('label[for="place_area"]')->text('')));
        $options = $crawler->filter('#place_area option');
        self::assertSame(
            [['', 'Bitte wählen'], [(string) $this->jugend->getId(), 'Jugend']],
            $options->each(static fn (Crawler $option): array => [$option->attr('value'), trim($option->text())])
        );
        self::assertSame('', $crawler->selectButton('Speichern')->form()->getValues()['place[area]']);
    }

    public function testMOD_35_AreaRequired(): void
    {
        $client = $this->clientWithPlaces();
        $client->loginUser(self::holderOfView($this->jugend));

        $client->request('GET', '/places/new');
        $client->submitForm('Speichern', ['place[name]' => 'Bolzplatz', 'place[area]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('label[for="place_area"]', 'Bereich');
        self::assertSelectorTextSame('#place_area.is-invalid ~ .invalid-feedback', 'Bitte wähle einen Bereich.');
        $stored = self::getContainer()->get(Connection::class)->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('places_place')
            ->where('name = :name')
            ->setParameter('name', 'Bolzplatz')
            ->executeQuery()
            ->fetchOne();
        self::assertSame(0, (int) $stored);
    }

    /**
     * A logged-out client with the module "places" enabled, the areas "Jugend" and "Sommerfest" and in each a
     * place: "Zeltlager" in "Jugend", "Festzelt" in "Sommerfest".
     */
    private function clientWithPlaces(): KernelBrowser
    {
        self::copyModule('places', 'places');
        self::enableModules('places');
        $client = self::clientWithoutUser();
        $this->jugend = self::createArea('Jugend');
        $this->sommerfest = self::createArea('Sommerfest');
        $this->createPlace('Zeltlager', $this->jugend);
        $this->createPlace('Festzelt', $this->sommerfest);

        return $client;
    }

    private function createPlace(string $name, Area $area): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $connection->insert('places_place', ['name' => $name, 'area_id' => $area->getId()]);
        $this->places[$name] = (int) $connection->lastInsertId();
    }

    private function pageOf(string $place): string
    {
        return '/places/' . $this->places[$place];
    }

    /**
     * A user who is no administrator and holds "places.view" through a role granted in this area.
     */
    private static function holderOfView(Area $area): User
    {
        $user = self::createUser('jugendleitung@example.org', false, self::PASSWORD);
        self::grantRole(self::createRole('Jugendleitung', ['places.view']), $user, $area);

        return $user;
    }

    /**
     * @return list<string> the names of the places the list shows
     */
    private static function listedPlaces(Crawler $crawler): array
    {
        return array_values(array_map(trim(...), $crawler->filter('.places li')->extract(['_text'])));
    }
}
