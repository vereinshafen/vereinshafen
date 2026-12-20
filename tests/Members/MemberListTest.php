<?php

namespace Vereinshafen\Core\Tests\Members;

use DateTimeImmutable;
use DateTimeZone;
use OpenSpout\Common\Entity\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Core\Tests\Support\SpreadsheetFile;
use Vereinshafen\Members\Field\FieldType;

final class MemberListTest extends MembersTestCase
{
    use InteractsWithLiveComponents;

    #[Test]
    public function MEM_04_FieldsInTheList(): void
    {
        $job = (int) self::storeField('beruf', 'Beruf')->getId();
        $key = (int) self::storeField('schluessel', 'Vereinsschlüssel', FieldType::Boolean, position: 2)->getId();
        $length = (int) self::storeField('laenge', 'Bootslänge', FieldType::Number, position: 3)->getId();
        $allergies = (int) self::storeField('allergien', 'Allergien', position: 4, inList: false)->getId();
        self::storeMember(self::input('Svea', 'Ankerberg'), [$job => 'Segelmacherin', $key => '1', $length => '12.5', $allergies => 'Haselnuss']);
        self::storeMember(self::input('Piet', 'Brandt'), [$job => 'Lotse']);

        $page = $this->list();
        self::assertRows(['Ankerberg', 'Brandt'], $page);
        $row = $page->filter('[data-list-row]')->first();
        foreach (['Beruf' => 'Segelmacherin', 'Vereinsschlüssel' => 'Ja', 'Bootslänge' => '12,5'] as $label => $value) {
            self::assertSame($value, $row->filter(sprintf('td[data-label="%s"]', $label))->text());
        }
        self::assertSame('Nein', $page->filter('[data-list-row]')->last()->filter('td[data-label="Vereinsschlüssel"]')->text());
        self::assertStringNotContainsString('Allergien', $page->filter('[data-list]')->text());
        self::assertStringNotContainsString('Haselnuss', $page->filter('[data-list]')->text());

        // A member without a value for the yes/no field counts as "Nein".
        foreach (['Beruf', 'Vereinsschlüssel'] as $label) {
            $sort = self::sortName($label, $page);
            self::assertNotNull($sort, sprintf('The list is not sortable by "%s".', $label));
            self::assertRows(['Brandt', 'Ankerberg'], $this->list(['sort' => $sort]));
            self::assertRows(['Ankerberg', 'Brandt'], $this->list(['sort' => '-' . $sort]));
        }
        self::assertNull(self::sortName('Bootslänge', $page), 'The list offers sorting by a number field.');
    }

    #[Test]
    #[DataProvider('searches')]
    public function MEM_05_Search(string $search): void
    {
        $job = (int) self::storeField('beruf', 'Beruf')->getId();
        $svea = self::input('Svea', 'Ankerberg');
        $svea->nickname = 'Wirbelwind';
        $svea->email = 'kontakt@example.org';
        $piet = self::input('Piet', 'Brandt');
        $piet->nickname = 'Kuddel';
        $piet->email = 'brandt@example.com';
        self::storeMember($svea, [$job => 'Segelmacherin']);
        self::storeMember($piet, [$job => 'Lotse']);

        self::assertRows(['Ankerberg'], $this->list(['q' => $search]));
    }

    /** @return iterable<string, array{string}> */
    public static function searches(): iterable
    {
        yield 'first name' => ['svea'];
        yield 'last name' => ['ankerberg'];
        yield 'first and last name' => ['Svea Ankerberg'];
        yield 'last and first name' => ['Ankerberg Svea'];
        yield 'nickname' => ['wirbel'];
        yield 'e-mail address' => ['kontakt@example.org'];
        yield 'custom text' => ['segelmacher'];
    }

    #[Test]
    public function MEM_05_Filters(): void
    {
        $active = self::storeStatus('Aktiv');
        $passive = self::storeStatus('Passiv', 2);
        $mate = self::storeRank('Steuermann');
        $captain = self::storeRank('Kapitän');
        self::storeMember(self::input('Svea', 'Ankerberg', $active, $mate));
        self::storeMember(self::input('Piet', 'Brandt', $active, $captain));
        self::storeMember(self::input('Merle', 'Claasen', $passive, $mate));
        $left = self::input('Jonte', 'Dahl', $active, $captain);
        $left->leftOn = self::today()->modify('-1 year');
        self::storeMember($left);
        $activeId = (string) $active->getId();
        $mateId = (string) $mate->getId();

        $page = $this->list();
        self::assertRows(['Ankerberg', 'Brandt', 'Claasen', 'Dahl'], $page);
        self::assertSame('Ausgetreten', $page->filter('[data-list] option[value="left"]')->text());
        self::assertRows(['Ankerberg', 'Brandt'], $this->list(['filters' => ['status' => $activeId]]));
        self::assertRows(['Ankerberg', 'Claasen'], $this->list(['filters' => ['rank' => $mateId]]));
        self::assertRows(['Ankerberg'], $this->list(['filters' => ['status' => $activeId, 'rank' => $mateId]]));
        self::assertRows(['Dahl'], $this->list(['filters' => ['status' => 'left']]));

        // The filter leaves two pages, so page 2 would still exist.
        for ($number = 1; $number <= ListDefinition::PAGE_SIZE; ++$number) {
            self::storeMember(self::input('Ole', sprintf('Ewald%02d', $number), $active));
        }
        $list = $this->createLiveComponent('Core:DataList', ['list' => 'members.members', 'page' => 2], $this->client)
            ->actingAs(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
        self::assertStringNotContainsString('Ankerberg', $list->render()->crawler()->text());
        $names = ['Ankerberg', 'Brandt'];
        for ($number = 1; count($names) < ListDefinition::PAGE_SIZE; ++$number) {
            $names[] = sprintf('Ewald%02d', $number);
        }
        self::assertRows($names, $list->set('filters.status', $activeId)->render()->crawler());
    }

    #[Test]
    public function MEM_06_Export(): void
    {
        $active = self::storeStatus('Aktiv');
        $passive = self::storeStatus('Passiv', 2);
        $job = (int) self::storeField('beruf', 'Beruf')->getId();
        $allergies = (int) self::storeField('allergien', 'Allergien', position: 2, inList: false)->getId();
        $svea = self::input('Svea', 'Ankerberg', $active);
        $svea->street = 'Am Alten Hafen 7';
        $svea->postalCode = '01010';
        $svea->city = 'Wien';
        $svea->country = 'AT';
        self::storeMember($svea, [$job => 'Segelmacherin', $allergies => 'Haselnuss']);
        self::storeMember(self::input('Piet', 'Brandt', $active));
        self::storeMember(self::input('Merle', 'Claasen', $passive));

        $page = $this->list(['filters' => ['status' => (string) $active->getId()]]);
        $this->client->click($page->selectLink('Exportieren')->link());
        self::assertResponseStatusCodeSame(200);
        self::assertMatchesRegularExpression('/^attachment;.*\.xlsx\b/', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $path = self::dataDir() . '/export.xlsx';
        file_put_contents($path, $this->client->getInternalResponse()->getContent());
        $rows = array_map(static fn(Row $row): array => $row->toArray(), SpreadsheetFile::rows($path));

        self::assertCount(3, $rows, 'The file has not exactly a header and the two members of the filter.');
        [$header, $first, $second] = $rows;
        foreach (['Svea', 'Ankerberg', 'Am Alten Hafen 7', '01010', 'Wien', 'Österreich'] as $value) {
            self::assertContains($value, $first);
        }
        self::assertContains('Brandt', $second);
        foreach (['Beruf' => 'Segelmacherin', 'Allergien' => 'Haselnuss'] as $label => $value) {
            $column = array_search($label, $header, true);
            self::assertIsInt($column, sprintf('The file has no column "%s".', $label));
            self::assertSame([$value, ''], [$first[$column], $second[$column]]);
        }
    }

    #[Test]
    public function MEM_07_WhoLeftStays(): void
    {
        $active = self::storeStatus('Aktiv');
        $yesterday = self::today()->modify('-1 day');
        foreach (['Ankerberg' => $yesterday, 'Brandt' => self::today(), 'Claasen' => null] as $lastName => $leftOn) {
            $input = self::input('Svea', $lastName, $active);
            $input->leftOn = $leftOn;
            self::storeMember($input);
        }

        $page = $this->list();
        self::assertRows(['Ankerberg', 'Brandt', 'Claasen'], $page);
        $rows = $page->filter('[data-list-row]');
        self::assertStringContainsString('Ausgetreten zum ' . $yesterday->format('d.m.Y'), $rows->eq(0)->text());
        self::assertStringNotContainsString('Ausgetreten', $rows->eq(1)->text());
        self::assertStringContainsString('3 Mitglieder, davon 1 ausgetreten', $page->filter('#content')->text());

        // The filters draw the line at the same day.
        self::assertRows(['Ankerberg'], $this->list(['filters' => ['status' => 'left']]));
        self::assertRows(['Brandt', 'Claasen'], $this->list(['filters' => ['status' => (string) $active->getId()]]));
    }

    /** @param array<string, mixed> $query */
    private function list(array $query = []): Crawler
    {
        $page = $this->client->request('GET', '/members', $query);
        self::assertResponseStatusCodeSame(200);

        return $page;
    }

    /** The name by which the list sorts the column with this heading; null if it is not sortable. */
    private static function sortName(string $label, Crawler $page): ?string
    {
        $heading = $page->filter('[data-list] thead th')->reduce(static fn(Crawler $cell): bool => $cell->text() === $label);
        self::assertCount(1, $heading, sprintf('The list has not exactly one column "%s".', $label));
        $button = $heading->filter('[data-sort]');

        return $button->count() === 0 ? null : $button->attr('data-sort');
    }

    private static function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone('Europe/Berlin'));
    }
}
