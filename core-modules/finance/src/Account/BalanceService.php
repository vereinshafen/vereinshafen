<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Intake\Intake;

#[Autoconfigure(public: true)]
final class BalanceService
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** The calendar day in Europe/Berlin. */
    public static function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone('Europe/Berlin'));
    }

    public function balance(int $accountId, DateTimeImmutable $on): int
    {
        return $this->balances([$accountId], $on)[$accountId] ?? 0;
    }

    /**
     * One query.
     *
     * @param list<int> $accountIds
     *
     * @return array<int, int> account id => cents
     */
    public function balances(array $accountIds, DateTimeImmutable $on): array
    {
        if ($accountIds === []) {
            return [];
        }
        $rows = $this->entityManager->createQueryBuilder()
            ->select('a.id AS id', 'a.openingBalanceCents AS opening', 'COALESCE(SUM(b.amountCents), 0) AS total')
            ->from(Account::class, 'a')
            ->leftJoin(Booking::class, 'b', 'WITH', 'b.account = a AND b.bookedOn <= :day')
            ->where('a.id IN (:ids)')
            ->groupBy('a.id', 'a.openingBalanceCents')
            ->setParameter('ids', $accountIds)
            ->setParameter('day', $on, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        $balances = [];
        foreach ($rows as $row) {
            $balances[(int) $row['id']] = (int) $row['opening'] + (int) $row['total'];
        }

        return $balances;
    }

    /**
     * Computed for the closing date of the intake.
     *
     * @throws InvalidArgumentException when it states no closing balance
     */
    public function compare(int $intakeId): BalanceCheck
    {
        $intake = $this->entityManager->find(Intake::class, $intakeId);
        if ($intake === null) {
            throw new InvalidArgumentException('No intake with id ' . $intakeId);
        }

        return $this->check($intake);
    }

    /**
     * Of the latest intake with a closing balance (closing date, then id).
     *
     * @param list<int> $accountIds
     *
     * @return array<int, BalanceCheck>
     */
    public function latestChecks(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }
        /** @var list<Intake> $intakes */
        $intakes = $this->entityManager->createQueryBuilder()
            ->select('i')
            ->from(Intake::class, 'i')
            ->where('IDENTITY(i.account) IN (:ids)')
            ->andWhere('i.closingBalanceCents IS NOT NULL AND i.closingDate IS NOT NULL')
            ->orderBy('i.closingDate', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->setParameter('ids', $accountIds)
            ->getQuery()
            ->getResult();

        $checks = [];
        foreach ($intakes as $intake) {
            $accountId = (int) $intake->getAccount()->getId();
            if (!isset($checks[$accountId])) {
                $checks[$accountId] = $this->check($intake);
            }
        }

        return $checks;
    }

    private function check(Intake $intake): BalanceCheck
    {
        $stated = $intake->getClosingBalanceCents();
        $on = $intake->getClosingDate();
        if ($stated === null || $on === null) {
            throw new InvalidArgumentException('The intake states no closing balance.');
        }

        return new BalanceCheck($on, $this->balance((int) $intake->getAccount()->getId(), $on), $stated);
    }
}
