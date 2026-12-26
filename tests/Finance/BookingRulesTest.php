<?php

namespace Vereinshafen\Core\Tests\Finance;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Form\FormTypeInterface;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\AreaTransferType;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingRefusedException;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Booking\BookingType;
use Vereinshafen\Finance\Booking\PartInput;
use Vereinshafen\Finance\FinanceModule;

/** BookingService refuses what the booking forms refuse, and categories and areas that are unknown or archived. */
final class BookingRulesTest extends FinanceTestCase
{
    private const string ARCHIVED_AREA = 'Altes Vereinsheim';
    private const string ARCHIVED_CATEGORY = 'Bootspflege';

    /**
     * Each case: the form type, its options and the values submitted to it, the field, and the call of the service
     * with the same value, given the ids of what is stored before.
     *
     * @return iterable<string, array{class-string<FormTypeInterface<mixed>>, array<string, mixed>, array<string, mixed>, string, Closure(array<string, int>): mixed}>
     */
    public static function formCases(): iterable
    {
        $bookings = static fn(): BookingService => self::service(BookingService::class);
        $long = str_repeat('a', 191);
        $input = static fn(array $ids, string $counterparty, string $purpose): BookingInput => new BookingInput($ids['account'], new DateTimeImmutable('2025-03-01'), -1200, $counterparty, $purpose);
        $bookingForm = ['accounts' => [], 'with_category' => false];

        yield 'create with a counterparty over 190 characters' => [BookingType::class, $bookingForm, ['counterparty' => $long, 'purpose' => 'Plakate'], 'counterparty', static fn(array $ids): mixed => $bookings()->create($input($ids, $long, 'Plakate'))];
        yield 'create with a blank purpose' => [BookingType::class, $bookingForm, ['counterparty' => '', 'purpose' => ''], 'purpose', static fn(array $ids): mixed => $bookings()->create($input($ids, '', ''))];
        yield 'update with a blank purpose' => [BookingType::class, $bookingForm, ['counterparty' => '', 'purpose' => ''], 'purpose', static function (array $ids) use ($bookings, $input): mixed {
            $bookings()->update($ids['booking'], $input($ids, 'Druckerei Blattwerk', ''));

            return null;
        }];
        yield 'area transfer with a blank purpose' => [AreaTransferType::class, ['areas' => []], ['purpose' => ''], 'purpose', static fn(array $ids): mixed => $bookings()->createAreaTransfer(new DateTimeImmutable('2025-03-01'), $ids['own'], $ids['other'], 2000, '')];
    }

    /**
     * @param class-string<FormTypeInterface<mixed>> $type
     * @param array<string, mixed>                   $options
     * @param array<string, mixed>                   $submitted
     * @param Closure(array<string, int>): mixed     $call
     */
    #[Test]
    #[DataProvider('formCases')]
    public function SEC_28_RefusedLikeForm(string $type, array $options, array $submitted, string $field, Closure $call): void
    {
        $container = self::getContainer();
        $ids = ActsAs::bySystem($container, static function (): array {
            $account = self::storeAccount('Girokonto', self::area());

            return [
                'own' => (int) self::area()->getId(),
                'other' => (int) self::area('Sommerfest')->getId(),
                'account' => (int) $account->getId(),
                'booking' => (int) self::storeBooking($account, -5000, purpose: 'Plakate')->getId(),
            ];
        });
        $shown = self::formErrors($type, null, $options, $submitted, $field);
        ActsAs::account($container, 'kassenwart', [FinanceModule::READ, FinanceModule::BOOK]);
        $before = self::bookingsState();

        self::assertRefusedLikeForm($field, $shown, static fn(): mixed => $call($ids));
        self::assertSame($before, self::bookingsState(), 'The refused call changed the bookings.');
    }

    /**
     * Each case: the call, given the ids of what is stored before, and the refusal: a BookingRefusal, an exception class,
     * or null when it is served.
     *
     * @return iterable<string, array{Closure(array<string, int>): mixed, BookingRefusal|class-string|null}>
     */
    public static function categoryCases(): iterable
    {
        $bookings = static fn(): BookingService => self::service(BookingService::class);
        $input = static fn(array $ids, ?int $category, string $purpose = 'Plakate'): BookingInput => new BookingInput($ids['account'], new DateTimeImmutable('2025-02-01'), -5000, 'Druckerei Blattwerk', $purpose, $category);
        $update = static fn(int $booking, BookingInput $with): Closure => static function () use ($bookings, $booking, $with): mixed {
            $bookings()->update($booking, $with);

            return null;
        };
        $split = static fn(int $booking, PartInput ...$parts): Closure => static function () use ($bookings, $booking, $parts): mixed {
            $bookings()->split($booking, array_values($parts));

            return null;
        };

        yield 'create with an unknown category' => [static fn(array $ids): mixed => $bookings()->create($input($ids, $ids['unknown'])), BookingRefusal::UnknownCategory];
        yield 'update with an unknown category' => [static fn(array $ids): mixed => $update($ids['booking'], $input($ids, $ids['unknown']))(), BookingRefusal::UnknownCategory];
        yield 'split with a part of an unknown category' => [static fn(array $ids): mixed => $split($ids['booking'], new PartInput($ids['own'], $ids['unknown'], -3000), new PartInput($ids['own'], null, -2000))(), BookingRefusal::UnknownCategory];
        yield 'changeMany with an unknown category' => [static fn(array $ids): mixed => $bookings()->changeMany([$ids['booking']], $ids['unknown'], null), InvalidArgumentException::class];
        yield 'create with an archived category' => [static fn(array $ids): mixed => $bookings()->create($input($ids, $ids['archived'])), BookingRefusal::CategoryArchived];
        yield 'update to an archived category' => [static fn(array $ids): mixed => $update($ids['booking'], $input($ids, $ids['archived']))(), BookingRefusal::CategoryArchived];
        yield 'changeMany to an archived category' => [static fn(array $ids): mixed => $bookings()->changeMany([$ids['booking']], $ids['archived'], null), BookingRefusal::CategoryArchived];
        yield 'update keeping its category archived since' => [static fn(array $ids): mixed => $update($ids['keeping'], $input($ids, $ids['archived'], 'Bootspflege Frühjahr'))(), null];
        yield 'split keeping the archived category on a part' => [static fn(array $ids): mixed => $split($ids['keeping'], new PartInput($ids['own'], $ids['archived'], -3000), new PartInput($ids['own'], null, -2000))(), null];
    }

    /**
     * @param Closure(array<string, int>): mixed $call
     * @param BookingRefusal|class-string|null   $refusal
     */
    #[Test]
    #[DataProvider('categoryCases')]
    public function SEC_28_Categories(Closure $call, BookingRefusal|string|null $refusal): void
    {
        $container = self::getContainer();
        $ids = ActsAs::bySystem($container, static function (): array {
            $own = self::area();
            $account = self::storeAccount('Girokonto', $own);
            $archived = self::storeCategory(self::ARCHIVED_CATEGORY);
            $keeping = self::storeBooking($account, -5000, purpose: 'Bootspflege', parts: [[$own, $archived, -5000]]);
            $archived->archiveAt(new DateTimeImmutable('2025-06-01'));
            self::store($archived);

            return [
                'own' => (int) $own->getId(),
                'account' => (int) $account->getId(),
                'booking' => (int) self::storeBooking($account, -5000, purpose: 'Plakate')->getId(),
                'keeping' => (int) $keeping->getId(),
                'archived' => (int) $archived->getId(),
                'unknown' => 1 + (int) self::connection()->fetchOne('SELECT MAX(id) FROM finance__category'),
            ];
        });
        ActsAs::account($container, 'kassenwart', [FinanceModule::READ, FinanceModule::BOOK]);

        self::assertOutcome($refusal, static fn(): mixed => $call($ids));
    }

    /** @return iterable<string, array{Closure(array<string, int>): mixed, BookingRefusal|null}> */
    public static function areaCases(): iterable
    {
        $bookings = static fn(): BookingService => self::service(BookingService::class);
        $split = static fn(int $booking, PartInput ...$parts): Closure => static function () use ($bookings, $booking, $parts): mixed {
            $bookings()->split($booking, array_values($parts));

            return null;
        };
        $transfer = static fn(int $from, int $to): mixed => $bookings()->createAreaTransfer(new DateTimeImmutable('2025-03-01'), $from, $to, 2000, 'Restbestand');

        yield 'split with a part in an archived area' => [static fn(array $ids): mixed => $split($ids['booking'], new PartInput($ids['own'], null, -3000), new PartInput($ids['archived'], null, -2000))(), BookingRefusal::AreaArchived];
        yield 'area transfer from an archived area' => [static fn(array $ids): mixed => $transfer($ids['archived'], $ids['own']), BookingRefusal::AreaArchived];
        yield 'area transfer to an archived area' => [static fn(array $ids): mixed => $transfer($ids['own'], $ids['archived']), BookingRefusal::AreaArchived];
        yield 'changeMany to an archived area' => [static fn(array $ids): mixed => $bookings()->changeMany([$ids['booking']], null, $ids['archived']), BookingRefusal::AreaArchived];
        yield 'split keeping a part in its own area archived since' => [static fn(array $ids): mixed => $split($ids['keeping'], new PartInput($ids['archived'], null, -3000), new PartInput($ids['own'], null, -2000))(), null];
    }

    /** @param Closure(array<string, int>): mixed $call */
    #[Test]
    #[DataProvider('areaCases')]
    public function SEC_28_ArchivedArea(Closure $call, ?BookingRefusal $refusal): void
    {
        $container = self::getContainer();
        $ids = ActsAs::bySystem($container, static function (): array {
            $own = self::area();
            $archived = self::area(self::ARCHIVED_AREA);
            $account = self::storeAccount('Girokonto', $own);
            $keeping = self::storeBooking($account, -5000, purpose: 'Miete Vereinsheim', parts: [[$archived, null, -5000]]);
            $archived->archiveAt(new DateTimeImmutable('2025-06-01'));
            self::store($archived);

            return [
                'own' => (int) $own->getId(),
                'archived' => (int) $archived->getId(),
                'booking' => (int) self::storeBooking($account, -5000, purpose: 'Plakate')->getId(),
                'keeping' => (int) $keeping->getId(),
            ];
        });
        ActsAs::account($container, 'kassenwart', [FinanceModule::READ, FinanceModule::BOOK]);

        self::assertOutcome($refusal, static fn(): mixed => $call($ids));
    }

    /**
     * The call is refused this way with nothing changed, or, with null, served.
     *
     * @param BookingRefusal|class-string|null $refusal
     * @param Closure(): mixed                 $call
     */
    private static function assertOutcome(BookingRefusal|string|null $refusal, Closure $call): void
    {
        $before = self::bookingsState();
        $caught = null;
        try {
            $call();
        } catch (BookingRefusedException|InvalidArgumentException $exception) {
            $caught = $exception;
        } finally {
            self::resetEntityManager();
        }

        if ($refusal === null) {
            self::assertNull($caught, 'The call was refused: ' . $caught?->getMessage());
            self::assertNotSame($before, self::bookingsState(), 'The call was not served.');

            return;
        }
        if ($refusal instanceof BookingRefusal) {
            self::assertInstanceOf(BookingRefusedException::class, $caught, 'The call was not refused as ' . $refusal->name . '.');
            self::assertSame($refusal, $caught->reason);
        } else {
            self::assertInstanceOf($refusal, $caught, 'The call was not refused with ' . $refusal . '.');
        }
        self::assertSame($before, self::bookingsState(), 'The refused call changed the bookings.');
    }
}
