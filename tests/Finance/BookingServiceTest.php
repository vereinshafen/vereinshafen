<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Listing\BulkResult;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingPart;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Booking\PartInput;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Log\LogAction;
use Vereinshafen\Finance\Log\LogEntry;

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

    /** @return iterable<string, array{bool, bool}> whether the call sets the category, and whether it sets the area */
    public static function changedValues(): iterable
    {
        yield 'category' => [true, false];
        yield 'area' => [false, true];
        yield 'both' => [true, true];
    }

    #[Test]
    #[DataProvider('changedValues')]
    public function FIN_21_ChangeManySetsCategoryAndArea(bool $setCategory, bool $setArea): void
    {
        self::actAs();
        $account = self::storeAccount();
        $advertising = self::stored(Category::class, ['name' => 'Werbung']);
        $rooms = self::stored(Category::class, ['name' => 'Raumkosten']);
        $festival = self::area('Sommerfest');
        $categorised = (int) self::storeBooking($account, -5000, parts: [[self::area(), $advertising, -5000]])->getId();
        $open = (int) self::storeBooking($account, -1200)->getId();

        $result = self::service(BookingService::class)->changeMany(
            [$categorised, $open],
            $setCategory ? $rooms->getId() : null,
            $setArea ? $festival->getId() : null,
        );

        self::assertEquals(new BulkResult(2), $result);
        $area = $setArea ? 'Sommerfest' : 'Verein';
        self::assertSame([[$area, $setCategory ? 'Raumkosten' : 'Werbung', -5000]], self::currentParts($categorised));
        self::assertSame([[$area, $setCategory ? 'Raumkosten' : null, -1200]], self::currentParts($open));
        self::assertSame('Verein', self::stored(Booking::class, ['id' => $open])->getAccount()?->getArea()->getName(), 'The area of the account changed.');
    }

    #[Test]
    public function FIN_21_ChangeManyLogsEachBooking(): void
    {
        self::actAs(self::principal('member:1', ['finance.read', 'finance.book']));
        $account = self::storeAccount();
        $advertising = self::stored(Category::class, ['name' => 'Werbung']);
        $rooms = self::stored(Category::class, ['name' => 'Raumkosten']);
        $first = (int) self::storeBooking($account, -5000, parts: [[self::area(), $advertising, -5000]])->getId();
        $second = (int) self::storeBooking($account, -1200)->getId();

        self::service(BookingService::class)->changeMany([$first, $second], $rooms->getId(), self::area('Sommerfest')->getId());

        $logged = [];
        foreach (self::logEntries() as $entry) {
            $id = (int) $entry->getBooking()->getId();
            self::assertArrayNotHasKey($id, $logged, 'A booking has more than one entry.');
            self::assertSame(LogAction::Updated, $entry->getAction());
            self::assertSame('member:1', $entry->getPrincipalKey());
            $logged[$id] = [$entry->getBefore(), $entry->getAfter()];
        }
        self::assertEquals([
            $first => [['parts' => [self::loggedPart('Verein', 'Werbung', -5000)]], ['parts' => [self::loggedPart('Sommerfest', 'Raumkosten', -5000)]]],
            $second => [['parts' => [self::loggedPart('Verein', null, -1200)]], ['parts' => [self::loggedPart('Sommerfest', 'Raumkosten', -1200)]]],
        ], $logged);
    }

    /** @return iterable<string, array{string, string}> the booking that cannot be changed; the reason it is counted under */
    public static function leftOut(): iterable
    {
        yield 'split' => ['split', 'split'];
        yield 'transfer' => ['transfer', 'not_regular'];
        yield 'area transfer' => ['area transfer', 'not_regular'];
        yield 'closed year' => ['closed year', 'year_closed'];
        yield 'area without the right' => ['foreign area', 'not_bookable'];
    }

    #[Test]
    #[DataProvider('leftOut')]
    public function FIN_22_LeavesOutWhatItCannotSet(string $case, string $reason): void
    {
        [$club, $festival, $youth] = [self::area(), self::area('Sommerfest'), self::area('Jugend')];
        $account = self::storeAccount(openedOn: '2024-01-01');
        $youthAccount = self::storeAccount('Jugendkasse', $youth, openedOn: '2024-01-01');
        $rooms = self::stored(Category::class, ['name' => 'Raumkosten']);
        $regular = (int) self::storeBooking($account, -1200)->getId();
        $other = match ($case) {
            'split' => self::storeBooking($account, -5000, parts: [[$club, null, -3000], [$club, null, -2000]]),
            'transfer' => self::storeBooking($account, -5000, kind: BookingKind::Transfer),
            'area transfer' => self::storeBooking(null, 0, parts: [[$club, null, -5000], [$festival, null, 5000]], kind: BookingKind::AreaTransfer),
            'closed year' => self::storeBooking($account, -5000, '2024-06-01'),
            default => self::storeBooking($youthAccount, -5000),
        };
        $other = (int) $other->getId();
        if ($case === 'closed year') {
            self::closeYear(2024);
        }
        self::principal('member:1', ['finance.read']);
        self::actAs(self::principal('member:1', ['finance.book'], $club, $festival));
        $before = self::currentParts($other);

        $result = self::service(BookingService::class)->changeMany([$regular, $other], $rooms->getId(), null);

        self::assertEquals(new BulkResult(1, [$reason => 1]), $result);
        self::assertSame([['Verein', 'Raumkosten', -1200]], self::currentParts($regular));
        self::assertSame($before, self::currentParts($other), 'The booking that is left out changed.');
        self::assertSame(
            [$regular],
            array_map(static fn(LogEntry $entry): ?int => $entry->getBooking()->getId(), self::logEntries()),
            'Not exactly the changed booking is logged.'
        );
    }

    /** @return iterable<string, array{string}> what the call names that it may not set */
    public static function refusedTargets(): iterable
    {
        yield 'area' => ['area'];
        yield 'category' => ['category'];
        yield 'neither' => ['neither'];
    }

    #[Test]
    #[DataProvider('refusedTargets')]
    public function FIN_22_RefusesWholeStep(string $target): void
    {
        $account = self::storeAccount();
        $rooms = self::stored(Category::class, ['name' => 'Raumkosten']);
        $youth = (int) self::area('Jugend')->getId();
        $ids = [(int) self::storeBooking($account, -1200)->getId(), (int) self::storeBooking($account, -5000)->getId()];
        $unknownCategory = 1 + (int) self::connection()->fetchOne('SELECT MAX(id) FROM finance__category');
        self::principal('member:1', ['finance.read']);
        self::actAs(self::principal('member:1', ['finance.book'], self::area()));
        $before = self::rows();

        try {
            if ($target === 'area') {
                self::service(BookingService::class)->changeMany($ids, $rooms->getId(), $youth);
            } elseif ($target === 'neither') {
                self::service(BookingService::class)->changeMany($ids, null, null);
            } else {
                self::service(BookingService::class)->changeMany($ids, $unknownCategory, null);
            }
            self::fail('The call was not refused.');
        } catch (AccessDeniedException $exception) {
            self::assertSame('area', $target, 'An unknown category is refused as missing right: ' . $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            self::assertContains($target, ['category', 'neither'], 'A foreign area is refused as invalid: ' . $exception->getMessage());
        }

        self::assertSame($before, self::rows());
        self::assertSame([], self::logEntries());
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

    /** @return list<array{string, string|null, int}> area, category and amount of each part as they are in the database now */
    private static function currentParts(int $bookingId): array
    {
        self::service(EntityManagerInterface::class)->clear();

        return self::parts($bookingId);
    }

    /** @return array{area: string, category: string|null, amount_cents: int} a part as the change log names it */
    private static function loggedPart(string $area, ?string $category, int $cents): array
    {
        return ['area' => $area, 'category' => $category, 'amount_cents' => $cents];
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
