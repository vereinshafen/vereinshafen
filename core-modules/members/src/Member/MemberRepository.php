<?php

namespace Vereinshafen\Members\Member;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final class MemberRepository
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function find(int $id): ?Member
    {
        return $this->entityManager->find(Member::class, $id);
    }

    /** LEFT JOIN of the latest period of m (NOT EXISTS a later one, ties by id): at most one row per member. Not selected. */
    public static function joinLatestPeriod(QueryBuilder $query, string $alias = 'p'): void
    {
        $query->leftJoin(Period::class, $alias, 'WITH', sprintf(
            '%1$s.member = m AND NOT EXISTS (SELECT later.id FROM %2$s later WHERE later.member = m AND (later.joinedOn > %1$s.joinedOn OR (later.joinedOn = %1$s.joinedOn AND later.id > %1$s.id)))',
            $alias,
            Period::class
        ));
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

    /** Another member has the same first and last name, without case; the query narrows, PHP decides. */
    public function hasNamesake(Member $member): bool
    {
        $first = mb_strtolower($member->getFirstName());
        $last = mb_strtolower($member->getLastName());
        /** @var list<Member> $others */
        $others = $this->entityManager->createQuery('SELECT m FROM ' . Member::class . ' m WHERE m.id <> :id AND LOWER(m.firstName) = :first AND LOWER(m.lastName) = :last')
            ->setParameter('id', $member->getId())
            ->setParameter('first', $first)
            ->setParameter('last', $last)
            ->getResult();

        foreach ($others as $other) {
            if (mb_strtolower($other->getFirstName()) === $first && mb_strtolower($other->getLastName()) === $last) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> "first last" of the other members with this address, without case; the query narrows, PHP decides */
    public function othersWithAddress(Member $member): array
    {
        $email = mb_strtolower(trim((string) $member->getEmail()));
        if ($email === '') {
            return [];
        }
        /** @var list<Member> $others */
        $others = $this->entityManager->createQuery('SELECT m FROM ' . Member::class . ' m WHERE m.id <> :id AND LOWER(m.email) = :email ORDER BY m.id')
            ->setParameter('id', $member->getId())
            ->setParameter('email', $email)
            ->getResult();

        return array_values(array_map(
            static fn(Member $other): string => $other->getFirstName() . ' ' . $other->getLastName(),
            array_filter($others, static fn(Member $other): bool => mb_strtolower(trim((string) $other->getEmail())) === $email),
        ));
    }

    /**
     * Status, rank and the custom values are loaded with the members, in one query, the periods in a second.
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
        self::joinLatestPeriod($query);
        if (!$filter->includeLeft) {
            $query->andWhere('p.leftOn IS NULL OR p.leftOn >= :today')->setParameter('today', Member::today(), 'date_immutable');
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
        if ($members !== []) {
            $this->entityManager->createQuery('SELECT m, pr FROM ' . Member::class . ' m LEFT JOIN m.periods pr WHERE m IN (:members)')
                ->setParameter('members', $members)
                ->getResult();
        }

        return $members;
    }

    /** @return array{total: int, left: int} left: those whose latest period ended before today */
    public function counts(): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(m.id) AS total', 'COALESCE(SUM(CASE WHEN p.leftOn < :today THEN 1 ELSE 0 END), 0) AS left_count')
            ->from(Member::class, 'm')
            ->setParameter('today', Member::today(), 'date_immutable');
        self::joinLatestPeriod($query);
        /** @var array{total: int|string|null, left_count: int|string|null} $row */
        $row = $query->getQuery()->getSingleResult();

        return ['total' => (int) $row['total'], 'left' => (int) $row['left_count']];
    }
}
