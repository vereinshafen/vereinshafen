<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\SystemPrincipal;
use Vereinshafen\Core\Security\AdminPassword;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\Member\MemberNotFoundException;

/** Stores the password of a member's account. */
final readonly class MemberPasswords
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PasswordHasherFactoryInterface $hashers,
        private Actor $actor,
        private InputRules $rules,
        private MemberDirectory $members,
    ) {
    }

    /**
     * The member's own account or the system; creates the account when it is missing.
     *
     * @throws AccessDeniedException
     * @throws MemberNotFoundException
     * @throws InputRefusedException   at `new_password`
     */
    public function set(int $memberId, string $plainPassword): void
    {
        if (!$this->actor->principal() instanceof SystemPrincipal) {
            $this->actor->requireOwn('member:' . $memberId);
        }
        $this->members->get($memberId);
        $this->rules->check(['new_password' => [$plainPassword, AdminPassword::constraints()['new_password']]]);
        $this->store($memberId, $this->hashers->getPasswordHasher(PasswordAuthenticatedUserInterface::class)->hash($plainPassword));
    }

    /**
     * Stores a hash made already, for the system only; creates the account when it is missing.
     *
     * @throws AccessDeniedException
     * @throws MemberNotFoundException
     */
    public function setHash(int $memberId, string $hash): void
    {
        $this->actor->requireSystem();
        $this->members->get($memberId);
        $this->store($memberId, $hash);
    }

    private function store(int $memberId, string $hash): void
    {
        $account = $this->entityManager->find(Account::class, $memberId);
        if ($account === null) {
            $account = new Account($memberId);
            $this->entityManager->persist($account);
        }
        $account->setPasswordHash($hash);
        $this->entityManager->flush();
    }
}
