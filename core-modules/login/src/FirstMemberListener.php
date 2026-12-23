<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Setup\SetupCompleted;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;

/** Creates the first member of the setup with a password and the roles "Mitglied" and "Vorstand" everywhere. */
final readonly class FirstMemberListener
{
    public function __construct(
        private MemberService $members,
        private MemberPasswords $passwords,
        private RoleService $roles,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** Runs after the listeners that create the roles (priority 0). */
    #[AsEventListener(priority: -10)]
    public function setupCompleted(SetupCompleted $event): void
    {
        $first = $event->firstMember;
        if ($first === null) {
            return;
        }

        $input = new MemberInput();
        $input->firstName = $first->firstName;
        $input->lastName = $first->lastName;
        $input->email = $first->email;
        $member = $this->members->create($input, [], 'admin');
        $memberId = (int) $member->getId();
        $this->passwords->setHash($memberId, $first->passwordHash);

        foreach (['Mitglied', 'Vorstand'] as $name) {
            $role = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => $name]);
            if ($role !== null) {
                $this->roles->grant($role, 'member:' . $memberId, null);
            }
        }
    }
}
