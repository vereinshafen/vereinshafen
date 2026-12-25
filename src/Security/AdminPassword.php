<?php

namespace Vereinshafen\Core\Security;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;

/** Hashes and stores a new administrator password. */
final class AdminPassword
{
    public const int MIN_LENGTH = 12;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Actor $actor,
        private readonly InputRules $rules,
    ) {
    }

    /**
     * The rules of the new password, by the field of the form that offers it.
     *
     * @return array<string, list<Constraint>>
     */
    public static function constraints(): array
    {
        return ['new_password' => [new Assert\NotBlank(), new Assert\Length(min: self::MIN_LENGTH, max: 4096)]];
    }

    /**
     * @throws AccessDeniedException unless the administrator acts
     * @throws InputRefusedException when the password breaks the rules
     */
    public function change(Admin $admin, string $newPassword): void
    {
        $this->actor->requireOwn('admin');
        $this->store($admin, $newPassword);
    }

    /**
     * @throws AccessDeniedException    unless the system acts
     * @throws NoAdministratorException when the setup has not run
     * @throws InputRefusedException    when the password breaks the rules
     */
    public function reset(string $newPassword): void
    {
        $this->actor->requireSystem();
        $admin = $this->entityManager->getRepository(Admin::class)->findOneBy([]);
        if ($admin === null) {
            throw new NoAdministratorException('The setup has not created the administrator yet.');
        }
        $this->store($admin, $newPassword);
    }

    private function store(Admin $admin, string $newPassword): void
    {
        $this->rules->check(['new_password' => [$newPassword, self::constraints()['new_password']]]);
        $admin->changePasswordHash($this->hasher->hashPassword($admin, $newPassword));
        $this->entityManager->flush();
    }
}
