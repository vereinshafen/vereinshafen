<?php

namespace Vereinshafen\Members\Member;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Field\FieldValue;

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
        if ($filter->missingRequired) {
            self::restrictToMissingRequired($query);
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

    /** Restricts the query to members who have not left and lack a required value: a required field that is not yes/no exists for which m has no value row. Needs joinLatestPeriod() with the alias p. */
    public static function restrictToMissingRequired(QueryBuilder $query): void
    {
        $query->andWhere('p.leftOn IS NULL OR p.leftOn >= :missing_today')->setParameter('missing_today', Member::today(), 'date_immutable');
        $query->andWhere(sprintf(
            "EXISTS (SELECT lf.id FROM %s lf WHERE lf.required = true AND lf.type <> '%s' AND NOT EXISTS (SELECT lv.value FROM %s lv WHERE lv.member = m AND lv.field = lf))",
            Field::class,
            FieldType::Boolean->value,
            FieldValue::class
        ));
    }

    /** Members who have left (MEM-09). */
    public function countLeft(): int
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from(Member::class, 'm')
            ->andWhere('p.leftOn < :today')->setParameter('today', Member::today(), 'date_immutable');
        self::joinLatestPeriod($query);

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /** Only members who have not left. */
    public function counts(): MemberCounts
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(m.id) AS total', 'COALESCE(SUM(CASE WHEN m.email IS NULL THEN 1 ELSE 0 END), 0) AS no_email')
            ->from(Member::class, 'm')
            ->andWhere('p.leftOn IS NULL OR p.leftOn >= :today')->setParameter('today', Member::today(), 'date_immutable');
        self::joinLatestPeriod($query);
        /** @var array{total: int|string|null, no_email: int|string|null} $row */
        $row = $query->getQuery()->getSingleResult();
        $missing = $this->entityManager->createQueryBuilder()->select('COUNT(m.id)')->from(Member::class, 'm');
        self::joinLatestPeriod($missing);
        self::restrictToMissingRequired($missing);

        return new MemberCounts((int) $row['total'], (int) $row['no_email'], (int) $missing->getQuery()->getSingleScalarResult());
    }
}
