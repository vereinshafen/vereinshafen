<?php

namespace Vereinshafen\Finance\Statement;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;

/** Which line of the statement a part or a transfer belongs to; shared by the calculator and the bookings behind a number. */
final class LineAssignment
{
    public static function noCategoryRef(int $cents): string
    {
        return $cents >= 0 ? StatementLine::NO_CATEGORY_INCOME : StatementLine::NO_CATEGORY_EXPENSE;
    }

    /** Restricts the query (alias b for bookings, p for parts) to the period and the selected areas. */
    public static function restrict(QueryBuilder $query, StatementQuery $statement, bool $transfers): void
    {
        $query->andWhere('b.bookedOn >= :from AND b.bookedOn <= :to')
            ->setParameter('from', $statement->from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $statement->to, Types::DATE_IMMUTABLE);
        if ($transfers) {
            $query->andWhere('b.kind IN (:kinds)')->setParameter('kinds', [BookingKind::Transfer, BookingKind::AreaTransfer]);
        } else {
            $query->andWhere('b.kind = :kind')->setParameter('kind', BookingKind::Regular);
        }
        if (!$statement->areas->isAll()) {
            $query->andWhere('IDENTITY(p.area) IN (:areas)')->setParameter('areas', $statement->areas->ids());
        }
    }

    /**
     * The transfer lines: per booking the sum of its parts in the selection, merged to one line per movement
     * (a booking and its partner), lines that come to 0 left out.
     *
     * @return array<int, array{cents: int, date: DateTimeImmutable, label: string, ids: array<int, int>}> by line id;
     *                                                                                                     ids: booking id => cents
     */
    public static function transferLines(EntityManagerInterface $entityManager, StatementQuery $statement): array
    {
        $query = $entityManager->createQueryBuilder()
            ->select('b.id AS id', 'IDENTITY(b.partner) AS partner', 'b.bookedOn AS day', 'b.purpose AS purpose', 'SUM(p.amountCents) AS cents')
            ->from(Booking::class, 'b')
            ->join('b.parts', 'p')
            ->groupBy('b.id', 'b.partner', 'b.bookedOn', 'b.purpose');
        self::restrict($query, $statement, true);

        $lines = [];
        /** @var list<array{id: int, partner: int|string|null, day: DateTimeImmutable, purpose: string, cents: int|string}> $rows */
        $rows = $query->getQuery()->getArrayResult();
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $lineId = $row['partner'] === null ? $id : min($id, (int) $row['partner']);
            $line = $lines[$lineId] ?? ['cents' => 0, 'date' => $row['day'], 'label' => $row['purpose'], 'ids' => [], 'first' => $id];
            $line['cents'] += (int) $row['cents'];
            $line['ids'][$id] = (int) $row['cents'];
            if ($row['day'] < $line['date']) {
                $line['date'] = $row['day'];
            }
            if ($id < $line['first']) {
                $line['label'] = $row['purpose'];
                $line['first'] = $id;
            }
            $lines[$lineId] = $line;
        }

        $result = [];
        foreach ($lines as $lineId => $line) {
            if ($line['cents'] !== 0) {
                $result[$lineId] = ['cents' => $line['cents'], 'date' => $line['date'], 'label' => $line['label'], 'ids' => $line['ids']];
            }
        }
        uasort($result, static fn(array $a, array $b): int => $a['date'] <=> $b['date']);

        return $result;
    }
}
