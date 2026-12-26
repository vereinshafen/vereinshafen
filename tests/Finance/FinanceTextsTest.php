<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Core\Tests\Support\GermanTexts;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\TaxSphere;
use Vereinshafen\Finance\Category\TaxSpheres;

final class FinanceTextsTest extends FinanceTestCase
{
    use GermanTexts;

    #[Test]
    #[DataProvider('pages')]
    public function UI_01_PagesUseTheGermanCatalogue(string $path, bool $spheres = false, bool $closed = false): void
    {
        $club = self::area();
        $festival = self::area('Sommerfest');
        $giro = self::storeAccount();
        $cash = self::storeAccount('Festkasse', $festival, AccountKinds::CASH);
        $category = self::storeCategory('Bootspflege');
        $archived = self::storeCategory('Altes Vereinsheim');
        $archived->archiveAt(new DateTimeImmutable('2025-06-01'));
        self::service(EntityManagerInterface::class)->flush();
        // One account that matches its import, one that differs.
        self::storeIntake($giro, 0, '2025-01-31');
        self::storeIntake($cash, 100, '2025-01-31');
        $split = self::storeBooking($giro, -23800, parts: [[$club, $category, -17800], [$festival, null, -6000]]);
        $unpaired = self::storeBooking($giro, 3000, kind: BookingKind::Transfer);
        $between = self::storeBooking(null, 0, parts: [[$club, null, -5000], [$festival, null, 5000]], kind: BookingKind::AreaTransfer);
        $paired = self::storeBooking($giro, -2000);
        $partner = self::storeBooking($cash, 2000);
        self::actAs();
        self::service(BookingService::class)->markTransfer((int) $paired->getId(), $partner->getId());
        if ($spheres) {
            $ids = array_map(static fn(Category $category): int => (int) $category->getId(), self::service(EntityManagerInterface::class)->getRepository(Category::class)->findAll());
            self::assertSame([], self::service(TaxSpheres::class)->save(true, array_fill_keys($ids, TaxSphere::Ideal)));
        }

        if ($closed) {
            // Leaves a log, a receipt and a closed year behind; 2024 stays open.
            self::service(BookingService::class)->update((int) $split->getId(), new BookingInput((int) $giro->getId(), new DateTimeImmutable('2025-02-02'), -23800, 'Druckerei Blattwerk', 'Plakate'));
            self::storeReceipt($split);
            self::storeAccount('Altes Konto', openedOn: '2024-01-01');
            self::closeYear();
        }

        $this->client->enableProfiler();
        $this->client->request('GET', strtr($path, [
            '{account}' => (string) $giro->getId(),
            '{category}' => (string) $category->getId(),
            '{archived}' => (string) $archived->getId(),
            '{split}' => (string) $split->getId(),
            '{unpaired}' => (string) $unpaired->getId(),
            '{paired}' => (string) $paired->getId(),
            '{between}' => (string) $between->getId(),
        ]));
        self::assertResponseStatusCodeSame(200);
        self::assertTextsAreGerman($this->client, 'finance');
    }

    /** @return iterable<string, array{0: string, 1?: bool, 2?: bool}> path, whether the tax spheres are switched on, and whether 2025 is closed */
    public static function pages(): iterable
    {
        yield 'bookings' => ['/finance'];
        yield 'new booking' => ['/finance/bookings/new'];
        yield 'page of a split booking' => ['/finance/bookings/{split}'];
        yield 'page of a transfer without its other side' => ['/finance/bookings/{unpaired}'];
        yield 'page of a paired transfer' => ['/finance/bookings/{paired}'];
        yield 'page of a transfer between areas' => ['/finance/bookings/{between}'];
        yield 'editing a booking' => ['/finance/bookings/{split}/edit'];
        yield 'new transfer between areas' => ['/finance/area-transfers/new'];
        yield 'accounts' => ['/finance/accounts'];
        yield 'new account' => ['/finance/accounts/new'];
        yield 'editing an account' => ['/finance/accounts/{account}'];
        yield 'categories' => ['/finance/categories'];
        yield 'new category' => ['/finance/categories/new'];
        yield 'new category with tax spheres' => ['/finance/categories/new', true];
        yield 'editing a category' => ['/finance/categories/{category}'];
        yield 'editing an archived category' => ['/finance/categories/{archived}'];
        yield 'tax spheres' => ['/finance/spheres'];
        yield 'years' => ['/finance/years', false, true];
        yield 'page of a booking with receipt, log and closed year' => ['/finance/bookings/{split}', false, true];
    }
}
