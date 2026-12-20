<?php

namespace Vereinshafen\Finance\Statement;

use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\Category\TaxSphere;
use Vereinshafen\Finance\Category\TaxSpheres;

#[Autoconfigure(public: true)]
final class StatementCalculator
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly TaxSpheres $spheres)
    {
    }

    public function compute(StatementQuery $query): Statement
    {
        $bySphere = $this->spheres->enabled();
        $builder = $this->entityManager->createQueryBuilder()
            ->select('c.id AS category', 'c.name AS name', 'c.kind AS kind', 'c.sphere AS sphere', 'SUM(p.amountCents) AS cents', 'COUNT(DISTINCT b.id) AS bookings')
            ->addSelect('CASE WHEN c.id IS NULL AND p.amountCents < 0 THEN 1 ELSE 0 END AS negative')
            ->from(Booking::class, 'b')
            ->join('b.parts', 'p')
            ->leftJoin('p.category', 'c')
            ->groupBy('c.id', 'c.name', 'c.kind', 'c.sphere', 'c.position', 'negative')
            ->orderBy('c.position')
            ->addOrderBy('c.id');
        LineAssignment::restrict($builder, $query, false);

        /** @var array<string, array{list<StatementLine>, list<StatementLine>}> $groups sphere value or '' => income, expenses */
        $groups = [];
        /** @var list<array{category: int|null, name: string|null, kind: CategoryKind|null, sphere: TaxSphere|null, cents: int|string, bookings: int|string, negative: int|string}> $rows */
        $rows = $builder->getQuery()->getArrayResult();
        $noCategory = [];
        foreach ($rows as $row) {
            $line = new StatementLine($row['category'] === null ? '' : 'c' . $row['category'], (string) $row['name'], (int) $row['cents'], (int) $row['bookings']);
            if ($row['category'] === null) {
                $noCategory[] = new StatementLine((int) $row['negative'] === 1 ? StatementLine::NO_CATEGORY_EXPENSE : StatementLine::NO_CATEGORY_INCOME, '', $line->cents, $line->bookings);
                continue;
            }
            $key = $bySphere ? ($row['sphere'] ?? throw new LogicException('A category has no sphere.'))->value : '';
            $groups[$key] ??= [[], []];
            $groups[$key][$row['kind'] === CategoryKind::Income ? 0 : 1][] = $line;
        }

        $result = [];
        if (!$bySphere) {
            $groups[''] ??= [[], []];
            $result[] = $this->group(null, $groups[''], $noCategory);
        } else {
            foreach (TaxSphere::cases() as $sphere) {
                if (isset($groups[$sphere->value])) {
                    $result[] = $this->group($sphere, $groups[$sphere->value], []);
                }
            }
            if ($noCategory !== []) {
                $result[] = $this->group(null, [[], []], $noCategory);
            }
        }

        $transfers = [];
        foreach (LineAssignment::transferLines($this->entityManager, $query) as $id => $line) {
            $transfers[] = new StatementLine('t' . $id, $line['label'], $line['cents'], count($line['ids']), $line['date']);
        }

        return new Statement($query, $bySphere, $result, $transfers, $this->uncategorisedBookings($query));
    }

    /**
     * @param array{list<StatementLine>, list<StatementLine>} $lines
     * @param list<StatementLine>                             $noCategory
     */
    private function group(?TaxSphere $sphere, array $lines, array $noCategory): StatementGroup
    {
        $income = $lines[0];
        $expenses = $lines[1];
        foreach ($noCategory as $line) {
            if ($line->ref === StatementLine::NO_CATEGORY_INCOME) {
                $income[] = $line;
            } else {
                $expenses[] = $line;
            }
        }

        return new StatementGroup($sphere, $income, $expenses);
    }

    private function uncategorisedBookings(StatementQuery $query): int
    {
        $builder = $this->entityManager->createQueryBuilder()
            ->select('COUNT(DISTINCT b.id)')
            ->from(Booking::class, 'b')
            ->join('b.parts', 'p')
            ->andWhere('p.category IS NULL');
        LineAssignment::restrict($builder, $query, false);

        return (int) $builder->getQuery()->getSingleScalarResult();
    }
}
