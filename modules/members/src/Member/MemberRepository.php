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

    /** @return list<string> "first last" of the members with this address, without case */
    public function namesWithAddress(string $email): array
    {
        /** @var list<Member> $members */
        $members = $this->entityManager->createQuery('SELECT m FROM ' . Member::class . ' m WHERE LOWER(m.email) = :email')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getResult();

        return array_map(static fn(Member $member): string => $member->getFirstName() . ' ' . $member->getLastName(), $members);
    }

    /**
     * Status, rank and the custom values are loaded with the members, in one query.
     *
     * @return list<Member> by last name, first name, id
     */
    public function findByFilter(MemberFilter $filter): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('m', 's', 'r', 'v')
            ->from(Member::class, 'm')
            ->leftJoin('m.status', 's')
            ->leftJoin('m.rank', 'r')
            ->leftJoin('m.values', 'v')
            ->orderBy('m.lastName')->addOrderBy('m.firstName')->addOrderBy('m.id');
        if ($filter->statusIds !== []) {
            $query->andWhere('s.id IN (:statusIds)')->setParameter('statusIds', $filter->statusIds);
        }
        if ($filter->rankIds !== []) {
            $query->andWhere('r.id IN (:rankIds)')->setParameter('rankIds', $filter->rankIds);
        }
        if (!$filter->includeLeft) {
            $query->andWhere('m.leftOn IS NULL OR m.leftOn >= :today')->setParameter('today', Member::today(), 'date_immutable');
        }
        $search = trim($filter->search);
        if ($search !== '') {
            $query->andWhere(
                "LOWER(CONCAT(m.firstName, ' ', m.lastName)) LIKE :search ESCAPE '!'"
                . " OR LOWER(CONCAT(m.lastName, ' ', m.firstName)) LIKE :search ESCAPE '!'"
                . " OR LOWER(m.nickname) LIKE :search ESCAPE '!'"
                . " OR LOWER(m.email) LIKE :search ESCAPE '!'"
            )->setParameter('search', '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%');
        }

        /** @var list<Member> $members */
        $members = $query->getQuery()->getResult();

        return $members;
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
