<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingPart;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Booking\PartInput;
use Vereinshafen\Finance\Category\Category;

final class BookingServiceTest extends FinanceTestCase
{
    #[Test]
    public function FIN_04_AreaOfTheAccount(): void
    {
        self::actAs();
        $bank = self::storeAccount();
        $cash = self::storeAccount('Festkasse', self::area('Sommerfest'));
        $category = self::stored(Category::class, ['name' => 'Werbung']);

        $new = (int) self::service(BookingService::class)->create(self::bookingInput($bank, -23800, $category))->getId();
        self::assertSame([['Verein', 'Werbung', -23800]], self::parts($new));

        $elsewhere = (int) self::storeBooking($bank, -5000, parts: [[self::area('Wintermarkt'), null, -5000]])->getId();
        $split = (int) self::storeBooking($bank, -5000, parts: [[self::area(), $category, -3000], [self::area('Wintermarkt'), null, -2000]])->getId();
        self::service(BookingService::class)->update($new, self::bookingInput($cash, -23800, $category));
        self::service(BookingService::class)->update($elsewhere, self::bookingInput($cash, -5000));
        self::service(BookingService::class)->update($split, self::bookingInput($cash, -5000));

        self::assertSame([['Sommerfest', 'Werbung', -23800]], self::parts($new));
        self::assertSame([['Wintermarkt', null, -5000]], self::parts($elsewhere));
        self::assertSame([['Verein', 'Werbung', -3000], ['Wintermarkt', null, -2000]], self::parts($split));
        foreach ([$new, $elsewhere, $split] as $id) {
            self::assertSame($cash->getId(), self::stored(Booking::class, ['id' => $id])->getAccount()?->getId());
        }
    }

    /** @return iterable<string, array{int, list<array{string, string|null, int}>, bool}> amount of the booking; area, category and amount of each part; whether they are stored */
    public static function splits(): iterable
    {
        yield 'two areas and categories' => [-23800, [['Verein', 'Werbung', -17800], ['Sommerfest', 'Raumkosten', -6000]], true];
        yield 'fee with the opposite sign' => [10000, [['Verein', 'Spenden', 10350], ['Verein', 'Gebühren', -350]], true];
        yield 'too little' => [-23800, [['Verein', null, -17800], ['Sommerfest', null, -5999]], false];
        yield 'too much' => [-23800, [['Verein', null, -17800], ['Sommerfest', null, -6001]], false];
        yield 'no part' => [-23800, [], false];
        yield 'a part of 0' => [-23800, [['Verein', null, -23800], ['Sommerfest', null, 0]], false];
    }

    /** @param list<array{string, string|null, int}> $parts */
    #[Test]
    #[DataProvider('splits')]
    public function FIN_05_PartsAddUp(int $cents, array $parts, bool $stored): void
    {
        self::actAs();
        $inputs = [];
        foreach ($parts as [$area, $category, $partCents]) {
            $categoryId = $category === null ? null : self::stored(Category::class, ['name' => $category])->getId();
            $inputs[] = new PartInput((int) self::area($area)->getId(), $categoryId, $partCents);
        }
        $id = (int) self::storeBooking(self::storeAccount(), $cents, parts: [[self::area('Wintermarkt'), null, $cents - 100], [self::area(), null, 100]])->getId();

        $refusal = self::refusalOf(static fn() => self::service(BookingService::class)->split($id, $inputs));

        self::assertSame($stored ? null : BookingRefusal::PartsDiffer, $refusal);
        self::assertSame($stored ? $parts : [['Wintermarkt', null, $cents - 100], ['Verein', null, 100]], self::parts($id));
    }

    #[Test]
    public function FIN_05_AmountOfASplitBooking(): void
    {
        self::actAs();
        $account = self::storeAccount();
        $single = (int) self::storeBooking($account, -5000)->getId();
        $split = (int) self::storeBooking($account, -5000, parts: [[self::area(), null, -3000], [self::area('Sommerfest'), null, -2000]])->getId();

        self::service(BookingService::class)->update($single, self::bookingInput($account, 7500));
        self::assertSame(7500, self::stored(Booking::class, ['id' => $single])->getAmountCents());
        self::assertSame([['Verein', null, 7500]], self::parts($single));

        $before = self::rows();
        $refusal = self::refusalOf(static fn() => self::service(BookingService::class)->update($split, self::bookingInput($account, -6000)));
        self::assertSame(BookingRefusal::AmountWhileSplit, $refusal);
        self::assertSame($before, self::rows());
    }

    /** @return iterable<string, array{string, string, string, string}> call; area of the account and of the only part before it; area of the new account or part, or of the partner */
    public static function foreignAreas(): iterable
    {
        yield 'create, account' => ['create', 'Verein', 'Verein', 'Sommerfest'];
        yield 'edit, former account' => ['update', 'Sommerfest', 'Verein', 'Verein'];
        yield 'edit, new account' => ['update', 'Verein', 'Verein', 'Sommerfest'];
        yield 'edit, part' => ['update', 'Verein', 'Sommerfest', 'Verein'];
        yield 'split, account' => ['split', 'Sommerfest', 'Verein', 'Verein'];
        yield 'split, former part' => ['split', 'Verein', 'Sommerfest', 'Verein'];
        yield 'split, new part' => ['split', 'Verein', 'Verein', 'Sommerfest'];
        yield 'pair, partner' => ['pair', 'Verein', 'Verein', 'Sommerfest'];
    }

    #[Test]
    #[DataProvider('foreignAreas')]
    public function ROLE_05_EveryAreaNeedsTheRight(string $call, string $accountArea, string $partArea, string $newArea): void
    {
        $accounts = [];
        foreach (['Verein', 'Sommerfest'] as $name) {
            $accounts[$name] = self::storeAccount('Konto ' . $name, self::area($name));
        }
        $id = (int) self::storeBooking($accounts[$accountArea], -5000, parts: [[self::area($partArea), null, -5000]])->getId();
        $partner = (int) self::storeBooking($accounts[$newArea], 5000)->getId();
        $newAreaId = (int) self::area($newArea)->getId();
        self::principal('member:1', ['finance.read']);
        self::actAs(self::principal('member:1', ['finance.book'], self::area()));
        $bookings = self::service(BookingService::class);
        // In its own area the account may book.
        $bookings->create(self::bookingInput($accounts['Verein'], -100));

        $before = self::rows();
        $denied = false;
        try {
            match ($call) {
                'create' => $bookings->create(self::bookingInput($accounts[$newArea], -5000)),
                'update' => $bookings->update($id, self::bookingInput($accounts[$newArea], -5000)),
                'pair' => $bookings->markTransfer($id, $partner),
                default => $bookings->split($id, [new PartInput($newAreaId, null, -5000)]),
            };
        } catch (AccessDeniedException) {
            $denied = true;
        }
        self::assertTrue($denied, 'The call was not refused.');
        self::assertSame($before, self::rows());
    }

    private static function bookingInput(Account $account, int $cents, ?Category $category = null): BookingInput
    {
        return new BookingInput((int) $account->getId(), new DateTimeImmutable('2025-03-01'), $cents, 'Druckerei Blattwerk', 'Plakate', $category?->getId());
    }

    /** @return list<array{string, string|null, int}> area, category and amount of each stored part */
    private static function parts(int $bookingId): array
    {
        return array_map(
            static fn(BookingPart $part): array => [$part->getArea()->getName(), $part->getCategory()?->getName(), $part->getAmountCents()],
            self::stored(Booking::class, ['id' => $bookingId])->getParts()
        );
    }

    /** @return list<list<array<string, mixed>>> all bookings and all parts as they are in the database */
    private static function rows(): array
    {
        return [
            self::connection()->fetchAllAssociative('SELECT * FROM finance__booking ORDER BY id'),
            self::connection()->fetchAllAssociative('SELECT * FROM finance__booking_part ORDER BY id'),
        ];
    }
}
