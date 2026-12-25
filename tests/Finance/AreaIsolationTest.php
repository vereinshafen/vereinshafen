<?php

namespace Vereinshafen\Core\Tests\Finance;

use Doctrine\ORM\EntityManagerInterface;
use DOMElement;
use OpenSpout\Common\Entity\Row;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\AreaWalk;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Core\Tests\Support\SpreadsheetFile;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingPart;
use Vereinshafen\Finance\Import\ImportService;
use Vereinshafen\Finance\Intake\Intake;

/** An account that reads and books in one area gets no record of another area (SEC-08). */
final class AreaIsolationTest extends FinanceTestCase
{
    use InteractsWithLiveComponents;

    /** The account of the synthetic camt report. */
    private const string IBAN = 'DE89370400440532013000';

    #[Test]
    public function SEC_08_PagesWithARecordOfAnotherArea(): void
    {
        $walk = new AreaWalk($this->client, $this->booker(), $this->recordsOfTheOtherArea());

        $findings = $walk->findings();

        self::assertContains('finance_booking_show', $walk->walked(), 'The walk did not reach the page of a booking.');
        self::assertSame([], $findings, 'Pages of a right that knows areas answer a record of another area.');
    }

    #[Test]
    public function SEC_08_UnknownPageIsReported(): void
    {
        $modules = ['finance', 'careless'];
        self::install(on: $modules);
        $this->client = self::createClient();
        foreach ($modules as $id) {
            self::service(MigrationRunner::class)->migrate($id);
        }

        $findings = (new AreaWalk($this->client, $this->booker(), $this->recordsOfTheOtherArea()))->findings('careless_');

        self::assertContains('careless_note: ' . AreaWalk::UNKNOWN_RECORD . ' notes/{id}', $findings);
    }

    #[Test]
    public function SEC_08_TransferPartner(): void
    {
        $booker = $this->booker();
        $own = self::storeBooking(self::storeAccount(), -20000, '2025-02-01', 'Aufladung');
        $foreign = self::storeBooking($this->otherAccount(), 20000, '2025-02-01', 'Gutschrift Süd');
        $log = count(self::logEntries());

        $page = $this->requestAs($booker, '/finance/bookings/' . $own->getId());
        self::assertResponseStatusCodeSame(200);
        $form = $page->filter('form[action$="/transfer"]');
        self::assertCount(1, $form, 'The page of the own booking has no form to mark a transfer.');
        $form = $form->form();
        $values = $form->getPhpValues();
        $values['partner'] = (string) $foreign->getId();
        $booker->during($this->client, fn() => $this->client->request('POST', $form->getUri(), $values));

        self::assertSame(['regular', null], self::transferState($own), 'The own booking was marked.');
        self::assertSame(['regular', null], self::transferState($foreign), 'The booking of another area was marked.');
        self::assertCount($log, self::logEntries(), 'A refused transfer was logged.');
    }

    #[Test]
    public function SEC_08_AccountOfAnImport(): void
    {
        $booker = $this->booker();
        $own = self::storeAccount('Girokonto Nord');
        $other = $this->otherAccount();

        foreach (['/finance/import', '/finance/import?account=' . $other->getId()] as $path) {
            $page = $this->requestAs($booker, $path);
            self::assertResponseStatusCodeSame(200, $path);
            $offered = $page->filter('form select option, form input[type="radio"], form input[type="hidden"]')->each(static fn(Crawler $field): string => (string) $field->attr('value'));
            self::assertContains((string) $own->getId(), $offered, $path . ': the own account is not offered.');
            self::assertNotContains((string) $other->getId(), $offered, $path . ': the account of another area is offered.');
        }

        // The upload names the account of another area, as a forged request would.
        $page = $this->requestAs($booker, '/finance/import?account=' . $own->getId());
        $form = $page->filter('form')->reduce(static fn(Crawler $form): bool => $form->filter('input[type="file"]')->count() === 1);
        self::assertCount(1, $form, 'The page has not exactly one form with a file field.');
        $field = (string) $form->filter('input[type="file"]')->attr('name');
        $form = $form->form();
        $values = $form->getPhpValues();
        $replaced = 0;
        array_walk_recursive($values, static function (mixed &$value) use ($own, $other, &$replaced): void {
            if ($value === (string) $own->getId()) {
                $value = (string) $other->getId();
                ++$replaced;
            }
        });
        self::assertGreaterThan(0, $replaced, 'The form names the account nowhere.');
        $upload = self::upload('umsaetze.xml', self::importFixtureContent('camt052-v08-synthetic.xml'));
        parse_str(rawurlencode($field) . '=0', $files);
        array_walk_recursive($files, static function (mixed &$value) use ($upload): void {
            $value = $upload;
        });
        $booker->during($this->client, fn() => $this->client->request($form->getMethod(), $form->getUri(), $values, $files));
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertDoesNotMatchRegularExpression('#/finance/import/[0-9a-f]{32}#', $location, 'The upload into an account of another area led to its preview.');

        // The preview list of an import into the account of another area, with the properties it has on the administrator's page.
        $token = $this->importInto($other);
        $this->client->getCookieJar()->clear();
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $page = $this->client->request('GET', '/finance/import/' . $token);
        self::assertResponseStatusCodeSame(200);
        $props = $page->filter('[data-live-name-value="Finance:ImportPreviewList"]')->attr('data-live-props-value');
        self::assertNotNull($props, 'The preview page has no preview list.');
        $booker->during($this->client, fn() => $this->client->request('POST', '/_components/Finance:ImportPreviewList', ['data' => sprintf('{"props":%s}', $props)], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
        self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404], 'The preview list of an import into another area is not refused.');

        self::service(EntityManagerInterface::class)->clear();
        self::assertSame([], self::service(EntityManagerInterface::class)->getRepository(Intake::class)->findBy(['account' => $other->getId()]), 'An import into the account of another area was stored.');
    }

    #[Test]
    public function SEC_08_SplitOfABooking(): void
    {
        $booker = $this->booker();
        $club = self::area();
        $south = $this->otherArea();
        $own = self::storeBooking(self::storeAccount(), -23800, purpose: 'Plakate drucken');
        $foreign = self::storeBooking($this->otherAccount(), -50000, purpose: 'Miete Süd');

        // The split form of a booking of another area, with the properties it has on the administrator's page.
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $page = $this->client->request('GET', '/finance/bookings/' . $foreign->getId());
        self::assertResponseStatusCodeSame(200);
        $props = $page->filter('[data-live-name-value="Finance:Split"]')->attr('data-live-props-value');
        self::assertNotNull($props, 'The page of the booking has no split form.');
        $values = $page->selectButton('Speichern')->form()->getPhpValues();
        $booker->during($this->client, fn() => $this->client->request('POST', '/_components/Finance:Split', ['data' => sprintf('{"props":%s}', $props)], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
        self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404], 'The split form of a booking of another area is shown.');
        $booker->during($this->client, fn() => $this->post($foreign, $values));
        self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404], 'The split of a booking of another area is accepted.');
        self::assertSame([[(int) $south->getId(), -50000]], self::parts($foreign));

        // The own booking, with a part placed into the area without finance.book.
        $page = $this->requestAs($booker, '/finance/bookings/' . $own->getId());
        self::assertResponseStatusCodeSame(200);
        $values = array_replace_recursive($page->selectButton('Speichern')->form()->getPhpValues(), ['booking' => ['parts' => [
            ['area' => (string) $club->getId(), 'category' => '', 'amount' => '178,00'],
            ['area' => (string) $south->getId(), 'category' => '', 'amount' => '60,00'],
        ]]]);
        $booker->during($this->client, fn() => $this->post($own, $values));
        self::assertFalse($this->client->getResponse()->isRedirection(), 'The split into an area without finance.book is accepted.');
        self::assertSame([[(int) $club->getId(), -23800]], self::parts($own));
    }

    #[Test]
    public function SEC_08_ListExport(): void
    {
        $booker = $this->booker();
        self::storeBooking(self::storeAccount(), -500, '2025-03-01', 'Porto Nord');
        $other = $this->otherAccount();
        self::storeBooking($other, -50000, '2025-03-02', 'Miete Süd');

        $exports = [
            'without a filter' => [],
            'filtered by the account of another area' => ['filters' => ['account' => (string) $other->getId()]],
            'searching its purpose' => ['q' => 'Miete Süd'],
        ];
        foreach ($exports as $case => $query) {
            $this->requestAs($booker, '/system/lists/finance.bookings/export?' . http_build_query($query));
            $status = $this->client->getResponse()->getStatusCode();
            if ($status === 403 || $status === 404) {
                continue;
            }
            self::assertSame(200, $status, $case);
            $path = self::dataDir() . '/export.xlsx';
            file_put_contents($path, $this->client->getInternalResponse()->getContent());
            $cells = implode(' ', array_map(static fn(Row $row): string => implode(' ', array_map(strval(...), array_filter($row->toArray(), is_scalar(...)))), SpreadsheetFile::rows($path)));
            self::assertStringNotContainsString('Miete Süd', $cells, $case . ': the export holds a booking of another area.');
            if ($query === []) {
                self::assertStringContainsString('Porto Nord', $cells, 'The export does not hold the own booking.');
            }
        }
    }

    #[Test]
    public function SEC_08_ListMassChange(): void
    {
        $booker = $this->booker();
        $giro = self::storeAccount();
        $own = self::storeBooking($giro, -500, '2025-03-01', 'Porto');
        $foreign = self::storeBooking($this->otherAccount(), -50000, '2025-03-02', 'Miete Süd');

        $this->massChange($booker, [$own, $foreign]);
        self::assertSame([null], self::categories($foreign), 'A booking of another area was changed.');

        // The same way with the own booking alone changes it: the request above was a valid one.
        $alone = self::storeBooking($giro, -700, '2025-03-03', 'Briefmarken');
        $this->massChange($booker, [$alone]);
        self::assertSame(['Werbung'], self::categories($alone));
    }

    /** An account that holds finance.read and finance.book in "Verein" only. */
    private function booker(): TestPrincipal
    {
        return self::principal('member:1', ['finance.read', 'finance.book'], self::area());
    }

    private function otherArea(): Area
    {
        return self::area('Süd');
    }

    private function otherAccount(): Account
    {
        $account = self::service(EntityManagerInterface::class)->getRepository(Account::class)->findOneBy(['name' => 'Konto Süd']);

        return $account ?? self::storeAccount('Konto Süd', $this->otherArea(), identifier: self::IBAN);
    }

    /**
     * Builders of new records of the other area, by the part of the address before their parameter; bookings as a regular one and as a transfer.
     *
     * @return array<string, non-empty-list<callable(array<string, string>): string>>
     */
    private function recordsOfTheOtherArea(): array
    {
        $booking = fn(): string => (string) self::storeBooking($this->otherAccount(), -50000, '2025-03-02', 'Miete Süd')->getId();
        $transfer = fn(): string => (string) self::storeBooking($this->otherAccount(), -50000, '2025-03-02', 'Umbuchung Süd', kind: BookingKind::Transfer)->getId();
        $receipt = static function (array $built) use ($booking): string {
            $id = $built['bookings/{id}'] ?? $booking();

            return (string) self::storeReceipt(self::stored(Booking::class, ['id' => (int) $id]))->getId();
        };

        return [
            'bookings/{id}' => [static fn(array $built): string => $booking(), static fn(array $built): string => $transfer()],
            'receipts/{receipt}' => [$receipt],
            'import/{token}' => [fn(array $built): string => $this->importInto($this->otherAccount())],
        ];
    }

    /** An import of the synthetic camt report into the account, by the administrator; returns its token. */
    private function importInto(Account $account): string
    {
        self::actAs();

        return self::service(ImportService::class)->upload((int) $account->getId(), self::importFile(self::importFixtureContent('camt052-v08-synthetic.xml')), 'umsaetze.xml');
    }

    /**
     * Ticks the bookings in the list as the administrator sees it, then sends its bulk form as this account, with the category "Werbung".
     *
     * @param list<Booking> $bookings
     */
    private function massChange(TestPrincipal $principal, array $bookings): void
    {
        $list = $this->createLiveComponent('Core:DataList', ['list' => 'finance.bookings', 'returnPath' => '/finance'], $this->client)
            ->actingAs(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $list->set('selected', array_map(static fn(Booking $booking): string => (string) $booking->getId(), $bookings));
        $rendered = $list->render()->crawler();
        $bar = $rendered->filter('form[data-bulk-bar]');
        self::assertCount(1, $bar, 'The list offers no bulk action.');
        $node = $bar->getNode(0);
        self::assertInstanceOf(DOMElement::class, $node);
        $values = (new Form($node, 'http://localhost/finance'))->getPhpValues();
        $category = $rendered->filter('form[data-bulk-bar] select option, select[form] option')->reduce(static fn(Crawler $option): bool => $option->text() === 'Werbung');
        self::assertGreaterThan(0, $category->count(), 'The bulk form offers no category "Werbung".');
        $select = $category->first()->ancestors()->filter('select')->first();
        parse_str(rawurlencode((string) $select->attr('name')) . '=' . rawurlencode((string) $category->first()->attr('value')), $chosen);
        $values = array_replace_recursive($values, $chosen);

        $principal->during($this->client, fn() => $this->client->request('POST', (string) $bar->attr('action'), $values));
    }

    /** @param array<string, mixed> $values */
    private function post(Booking $booking, array $values): Crawler
    {
        return $this->client->request('POST', sprintf('/finance/bookings/%d/split', $booking->getId()), $values, [], ['HTTP_ORIGIN' => 'http://localhost']);
    }

    /** @return array{string, int|null} kind and id of the partner, as in the database now */
    private static function transferState(Booking $booking): array
    {
        self::service(EntityManagerInterface::class)->clear();
        $stored = self::stored(Booking::class, ['id' => $booking->getId()]);

        return [$stored->getKind()->value, $stored->getPartner()?->getId()];
    }

    /** @return list<array{int, int}> area id and signed cents of each part, as in the database now */
    private static function parts(Booking $booking): array
    {
        self::service(EntityManagerInterface::class)->clear();

        return array_map(
            static fn(BookingPart $part): array => [(int) $part->getArea()->getId(), $part->getAmountCents()],
            self::stored(Booking::class, ['id' => $booking->getId()])->getParts()
        );
    }

    /** @return list<string|null> the category of each part, as in the database now */
    private static function categories(Booking $booking): array
    {
        self::service(EntityManagerInterface::class)->clear();

        return array_map(
            static fn(BookingPart $part): ?string => $part->getCategory()?->getName(),
            self::stored(Booking::class, ['id' => $booking->getId()])->getParts()
        );
    }
}
