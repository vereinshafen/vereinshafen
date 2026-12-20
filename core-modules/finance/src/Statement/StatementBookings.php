<?php

namespace Vereinshafen\Finance\Statement;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Finance\Booking\Booking;

#[Autoconfigure(public: true)]
final class StatementBookings
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * The bookings counted in the given refs (see StatementLine; 't' = every transfer), by date then id.
     *
     * @param list<string> $refs
     *
     * @return list<StatementEntry>
     */
    public function find(StatementQuery $query, array $refs): array
    {
        $cents = [];
        $regular = array_values(array_filter($refs, static fn(string $ref): bool => $ref !== StatementLine::TRANSFERS && !str_starts_with($ref, 't')));
        if ($regular !== []) {
            $builder = $this->entityManager->createQueryBuilder()
                ->select('b.id AS id', 'IDENTITY(p.category) AS category', 'p.amountCents AS cents')
                ->from(Booking::class, 'b')
                ->join('b.parts', 'p');
            LineAssignment::restrict($builder, $query, false);
            /** @var list<array{id: int, category: int|string|null, cents: int|string}> $rows */
            $rows = $builder->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                $ref = $row['category'] === null ? LineAssignment::noCategoryRef((int) $row['cents']) : 'c' . $row['category'];
                if (in_array($ref, $regular, true)) {
                    $cents[(int) $row['id']] = ($cents[(int) $row['id']] ?? 0) + (int) $row['cents'];
                }
            }
        }

        $transferRefs = array_filter($refs, static fn(string $ref): bool => str_starts_with($ref, 't'));
        if ($transferRefs !== []) {
            foreach (LineAssignment::transferLines($this->entityManager, $query) as $lineId => $line) {
                if (in_array(StatementLine::TRANSFERS, $transferRefs, true) || in_array('t' . $lineId, $transferRefs, true)) {
                    foreach ($line['ids'] as $id => $part) {
                        $cents[$id] = $part;
                    }
                }
            }
        }
        if ($cents === []) {
            return [];
        }

        $entries = [];
        foreach ($this->entityManager->getRepository(Booking::class)->findBy(['id' => array_keys($cents)]) as $booking) {
            $entries[] = new StatementEntry($booking, $cents[(int) $booking->getId()]);
        }
        usort($entries, static fn(StatementEntry $a, StatementEntry $b): int => [$a->booking->getBookedOn(), $a->booking->getId()] <=> [$b->booking->getBookedOn(), $b->booking->getId()]);

        return $entries;
    }
}
