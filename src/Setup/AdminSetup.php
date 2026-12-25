<?php

namespace Vereinshafen\Core\Setup;

use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Security\AdminRepository;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\RefusedMessage;

/** Creates the administrator, the club name and the area "Verein" in one transaction. */
final class AdminSetup
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Settings $settings,
        private readonly AreaService $areas,
        private readonly EventDispatcherInterface $events,
        private readonly Actor $actor,
        private readonly InputRules $rules,
        private readonly AdminRepository $admins,
    ) {
    }

    /**
     * The rules of the first page, by the field of the form.
     *
     * @return array<string, list<Constraint>>
     */
    public static function constraints(): array
    {
        return [
            'club_name' => [new Assert\NotBlank(), new Assert\Length(max: 190)],
            'email' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 255)],
            'password' => [new Assert\NotBlank(), new Assert\Length(min: 12, max: 4096)],
        ];
    }

    /**
     * The rules of the second page (the first member), by the field of the form.
     *
     * @return array<string, list<Constraint>>
     */
    public static function firstMemberConstraints(): array
    {
        return [
            'first_member.first_name' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
            'first_member.last_name' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
            'first_member.email' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 190)],
            'first_member.password' => [new Assert\NotBlank(), new Assert\Length(min: 12, max: 4096)],
        ];
    }

    /**
     * The administrator password arrives hashed, because the first page keeps only the hash in the session.
     *
     * @throws \Symfony\Component\Security\Core\Exception\AccessDeniedException unless the system acts
     * @throws InputRefusedException                                            for input the forms refuse, and for a second setup
     */
    public function run(string $clubName, string $email, string $passwordHash, ?FirstMember $firstMember = null): void
    {
        $this->actor->requireSystem();
        $this->entityManager->wrapInTransaction(function () use ($clubName, $email, $passwordHash, $firstMember): void {
            if ($this->admins->exists()) {
                throw new InputRefusedException(['setup' => [new RefusedMessage('setup.already_done', [], 'core')]]);
            }
            $this->checkInput($clubName, $email, $firstMember);
            $this->entityManager->persist(new Admin($email, $passwordHash));
            $this->entityManager->flush();
            $this->settings->set('club.name', $clubName);
            $this->events->dispatch(new SetupCompleted((int) $this->areas->create('Verein')->getId(), $firstMember));
        });
    }

    /** @throws InputRefusedException */
    public function hashAdminPassword(string $plainPassword): string
    {
        $this->rules->check(['password' => [$plainPassword, self::constraints()['password']]]);

        return $this->hasher->hashPassword(new Admin('', ''), $plainPassword);
    }

    /**
     * Both kinds of account use the one hasher of PasswordAuthenticatedUserInterface.
     *
     * @throws InputRefusedException
     */
    public function hashMemberPassword(string $plainPassword): string
    {
        $this->rules->check(['first_member.password' => [$plainPassword, self::firstMemberConstraints()['first_member.password']]]);

        return $this->hasher->hashPassword(new Admin('', ''), $plainPassword);
    }

    /** @throws InputRefusedException with every field the forms would refuse */
    private function checkInput(string $clubName, string $email, ?FirstMember $firstMember): void
    {
        $first = self::constraints();
        $fields = ['club_name' => [$clubName, $first['club_name']], 'email' => [$email, $first['email']]];
        if ($firstMember !== null) {
            $member = self::firstMemberConstraints();
            $fields['first_member.first_name'] = [$firstMember->firstName, $member['first_member.first_name']];
            $fields['first_member.last_name'] = [$firstMember->lastName, $member['first_member.last_name']];
            $fields['first_member.email'] = [$firstMember->email, $member['first_member.email']];
        }

        try {
            $this->rules->check($fields);
            $refused = [];
        } catch (InputRefusedException $refusal) {
            $refused = $refusal->fields;
        }
        if ($firstMember !== null && mb_strtolower(trim($firstMember->email)) === mb_strtolower(trim($email))) {
            $refused['first_member.email'][] = new RefusedMessage('setup.email_is_admin', [], 'core');
        }
        if ($refused !== []) {
            throw new InputRefusedException($refused);
        }
    }
}
