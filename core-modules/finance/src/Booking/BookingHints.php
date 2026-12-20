<?php

namespace Vereinshafen\Finance\Booking;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\Receipt\Receipt;

/** Regular bookings without a receipt or with a part without a category; transfers never count. */
#[Autoconfigure(public: true)]
final class BookingHints
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FinanceAccess $access,
    ) {
    }

    /** Adds the condition (EXISTS, E84); $alias is the booking. */
    public static function restrict(QueryBuilder $query, string $alias, BookingHint $hint): void
    {
        $sub = $alias . '_hint';
        $query->andWhere(match ($hint) {
            BookingHint::NoCategory => sprintf("%s.kind = 'regular' AND EXISTS (SELECT 1 FROM %s %s WHERE %s.booking = %s AND %s.category IS NULL)", $alias, BookingPart::class, $sub, $sub, $alias, $sub),
            BookingHint::NoReceipt => sprintf(
                "%s.kind = 'regular' AND %s.noReceipt = false AND NOT EXISTS (SELECT 1 FROM %s %s WHERE %s.booking = %s)"
                . ' AND EXISTS (SELECT 1 FROM %s %s_p LEFT JOIN %s_p.category %s_c WHERE %s_p.booking = %s AND (%s_c.id IS NULL OR %s_c.noReceipts = false))',
                $alias,
                $alias,
                Receipt::class,
                $sub,
                $sub,
                $alias,
                BookingPart::class,
                $sub,
                $sub,
                $sub,
                $sub,
                $alias,
                $sub,
                $sub,
            ),
        });
    }

    public static function applies(Booking $booking, BookingHint $hint): bool
    {
        if ($booking->getKind() !== BookingKind::Regular) {
            return false;
        }

        return match ($hint) {
            BookingHint::NoReceipt => $booking->getReceipts() === [] && self::exemption($booking) === null,
            BookingHint::NoCategory => array_any($booking->getParts(), static fn(BookingPart $part): bool => $part->getCategory() === null),
        };
    }

    /** Why a booking needs no receipt: 'mark', 'category' or null (it needs one, or it is no regular booking). */
    public static function exemption(Booking $booking): ?string
    {
        if ($booking->getKind() !== BookingKind::Regular) {
            return null;
        }
        if ($booking->isNoReceipt()) {
            return 'mark';
        }

        return array_all($booking->getParts(), static fn(BookingPart $part): bool => $part->getCategory()?->isNoReceipts() === true) ? 'category' : null;
    }

    /** Among the bookings the account may read. */
    public function countReadable(BookingHint $hint): int
    {
        $query = $this->query($hint);
        $this->access->restrict($query, 'b');

        return $this->count($query);
    }

    /** Among all bookings of the year. */
    public function countInYear(BookingHint $hint, int $year): int
    {
        $query = $this->query($hint)
            ->andWhere('b.bookedOn >= :from AND b.bookedOn <= :to')
            ->setParameter('from', new DateTimeImmutable($year . '-01-01'), 'date_immutable')
            ->setParameter('to', new DateTimeImmutable($year . '-12-31'), 'date_immutable');

        return $this->count($query);
    }

    private function query(BookingHint $hint): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()->select('COUNT(b.id)')->from(Booking::class, 'b');
        self::restrict($query, 'b', $hint);

        return $query;
    }

    private function count(QueryBuilder $query): int
    {
        return (int) $query->getQuery()->getSingleScalarResult();
    }
}
