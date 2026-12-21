<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Members\Member\MemberDeleted;

final readonly class LoginListener
{
    public function __construct(private EntityManagerInterface $entityManager, private RoleGranting $granting)
    {
    }

    /** A deleted member leaves no account, token or role grant. */
    #[AsEventListener]
    public function memberDeleted(MemberDeleted $event): void
    {
        foreach ([Account::class, Token::class] as $class) {
            $this->entityManager->createQuery(sprintf('DELETE FROM %s e WHERE e.memberId = :id', $class))
                ->setParameter('id', $event->id)
                ->execute();
        }
        $this->granting->forget('member:' . $event->id);
    }
}
