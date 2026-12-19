<?php

namespace Vereinshafen\Core\Security;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** @extends ServiceEntityRepository<Admin> */
final class AdminRepository extends ServiceEntityRepository implements UserLoaderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Admin::class);
    }

    /** Finds the administrator by user name or e-mail address, trimmed and case-insensitive. */
    public function loadUserByIdentifier(string $identifier): ?UserInterface
    {
        $login = mb_strtolower(trim($identifier));

        return $this->createQueryBuilder('a')
            ->where('LOWER(a.username) = :login OR LOWER(a.email) = :login')
            ->setParameter('login', $login)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function exists(): bool
    {
        return $this->getEntityManager()->getConnection()->fetchOne('SELECT 1 FROM core__admin') !== false;
    }
}
