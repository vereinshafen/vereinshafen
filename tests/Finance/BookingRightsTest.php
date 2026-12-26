<?php

namespace Vereinshafen\Core\Tests\Finance;

use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Booking\PartInput;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\FinanceModule;

/** Every writer of bookings asks for finance.book in the areas the booking concerns. */
final class BookingRightsTest extends FinanceTestCase
{
    private const string OWN_AREA = 'Verein';
    private const string OTHER_AREA = 'Sommerfest';

    /**
     * Each case: the step under test, given the ids of what is stored before, and whether nobody acting is refused as well.
     *
     * @return iterable<string, array{Closure(array<string, int>): mixed, bool}>
     */
    public static function steps(): iterable
    {
        $bookings = static fn(): BookingService => self::service(BookingService::class);

        yield 'create' => [static fn(array $ids): mixed => $bookings()->create(new BookingInput($ids['account'], new DateTimeImmutable('2025-03-01'), -1200, 'Druckerei Blattwerk', 'Plakate')), true];
        yield 'update' => [static function (array $ids) use ($bookings): mixed {
            $bookings()->update($ids['booking'], new BookingInput($ids['account'], new DateTimeImmutable('2025-02-01'), -5000, 'Druckerei Blattwerk', 'Plakate für das Sommerfest'));

            return null;
        }, false];
        yield 'split' => [static function (array $ids) use ($bookings): mixed {
            $bookings()->split($ids['booking'], [new PartInput($ids['own'], null, -3000), new PartInput($ids['own'], null, -2000)]);

            return null;
        }, false];
        yield 'changeMany' => [static fn(array $ids): mixed => $bookings()->changeMany([$ids['booking']], $ids['category'], $ids['own']), false];
        yield 'markTransfer' => [static function (array $ids) use ($bookings): mixed {
            $bookings()->markTransfer($ids['booking'], null);

            return null;
        }, false];
        yield 'unmarkTransfer' => [static function (array $ids) use ($bookings): mixed {
            $bookings()->unmarkTransfer($ids['transfer']);

            return null;
        }, false];
        yield 'markNoReceipt' => [static function (array $ids) use ($bookings): mixed {
            $bookings()->markNoReceipt($ids['booking'], true);

            return null;
        }, false];
        yield 'attachReceipt' => [static fn(array $ids): mixed => $bookings()->attachReceipt($ids['booking'], self::upload('Rechnung.pdf', self::receiptContent())), false];
        yield 'removeReceipt' => [static function (array $ids) use ($bookings): mixed {
            $bookings()->removeReceipt($ids['withReceipt'], $ids['receipt']);

            return null;
        }, false];
        yield 'createAreaTransfer' => [static fn(array $ids): mixed => $bookings()->createAreaTransfer(new DateTimeImmutable('2025-03-01'), $ids['own'], $ids['other'], 2000, 'Zuschuss Sommerfest'), false];
    }

    /** @param Closure(array<string, int>): mixed $step */
    #[Test]
    #[DataProvider('steps')]
    public function SEC_27_Rights(Closure $step, bool $nobodyToo): void
    {
        $container = self::getContainer();
        $ids = ActsAs::bySystem($container, static function (): array {
            $own = self::area(self::OWN_AREA);
            $other = self::area(self::OTHER_AREA);
            $account = self::storeAccount('Girokonto', $own);
            $withReceipt = self::storeBooking($account, -900, purpose: 'Briefmarken');

            return [
                'own' => (int) $own->getId(),
                'other' => (int) $other->getId(),
                'account' => (int) $account->getId(),
                'booking' => (int) self::storeBooking($account, -5000, purpose: 'Plakate')->getId(),
                'transfer' => (int) self::storeBooking($account, 3000, purpose: 'Umbuchung', kind: BookingKind::Transfer)->getId(),
                'withReceipt' => (int) $withReceipt->getId(),
                'receipt' => (int) self::storeReceipt($withReceipt)->getId(),
                'category' => (int) self::stored(Category::class, ['name' => 'Raumkosten'])->getId(),
            ];
        });
        $before = self::bookingsState();

        if ($nobodyToo) {
            ActsAs::nobody($container);
            self::assertRefused($step, $ids, 'Nobody acting was served.');
            self::assertSame($before, self::bookingsState(), 'The step refused for nobody changed something.');
        }

        ActsAs::account($container, 'buchhalter', [FinanceModule::BOOK], self::area(self::OTHER_AREA));
        self::assertRefused($step, $ids, 'An account holding finance.book in the other area only was served.');
        self::assertSame($before, self::bookingsState(), 'The refused step changed a booking, a part, the log, a receipt or a file.');
        self::assertStorageHolds('Quittung.pdf');

        ActsAs::account($container, 'kassenwart', [FinanceModule::BOOK], self::area(self::OWN_AREA), self::area(self::OTHER_AREA));
        $step($ids);
        self::assertNotSame($before, self::bookingsState(), 'An account holding finance.book in both areas was not served.');
    }

    /**
     * @param Closure(array<string, int>): mixed $step
     * @param array<string, int>                 $ids
     */
    private static function assertRefused(Closure $step, array $ids, string $message): void
    {
        $refused = false;
        try {
            $step($ids);
        } catch (AccessDeniedException) {
            $refused = true;
        } finally {
            self::resetEntityManager();
        }
        self::assertTrue($refused, $message);
    }
}
