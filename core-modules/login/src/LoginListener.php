<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Dashboard\DashboardLayout;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\SecondFactor\SecondFactor;
use Vereinshafen\Members\Member\MemberDeleted;
use Vereinshafen\Members\Member\MemberSaved;

final readonly class LoginListener
{
    public function __construct(private EntityManagerInterface $entityManager, private RoleGranting $granting, private DashboardLayout $dashboardLayout, private LoginTokens $tokens, private SecondFactor $secondFactor, #[Autowire(service: 'vereinshafen.system_scope')] private SystemScope $scope)
    {
    }

    /** A changed e-mail address ends the member's open invitation and reset links. */
    #[AsEventListener]
    public function memberSaved(MemberSaved $event): void
    {
        if (in_array('email', $event->changed, true)) {
            $this->scope->run(fn() => $this->tokens->endAllOf($event->id));
        }
    }

    /** A deleted member leaves no account, token or role grant. */
    #[AsEventListener]
    // @phpstan-ignore vereinshafen.unaskedWrite (the clean-up runs inside the system scope it opens on the core's event)
    public function memberDeleted(MemberDeleted $event): void
    {
        $this->scope->run(function () use ($event): void {
            foreach ([Account::class, Token::class] as $class) {
                $this->entityManager->createQuery(sprintf('DELETE FROM %s e WHERE e.memberId = :id', $class))
                    ->setParameter('id', $event->id)
                    ->execute();
            }
            $this->granting->forget('member:' . $event->id);
            $this->dashboardLayout->forget('member:' . $event->id);
            $this->secondFactor->forget('member:' . $event->id);
        });
    }
}
