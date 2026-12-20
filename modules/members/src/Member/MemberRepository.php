<?php

namespace Vereinshafen\Members\Member;

use Doctrine\ORM\EntityManagerInterface;

final class MemberRepository
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function find(int $id): ?Member
    {
        return $this->entityManager->find(Member::class, $id);
    }

    /** @return array{total: int, left: int} left: those whose leaving date lies before today */
    public function counts(): array
    {
        $today = Member::today();
        /** @var array{total: int|string|null, left_count: int|string|null} $row */
        $row = $this->entityManager->createQuery(
            'SELECT COUNT(m.id) AS total, COALESCE(SUM(CASE WHEN m.leftOn < :today THEN 1 ELSE 0 END), 0) AS left_count FROM ' . Member::class . ' m'
        )->setParameter('today', $today, 'date_immutable')->getSingleResult();

        return ['total' => (int) $row['total'], 'left' => (int) $row['left_count']];
    }
}
