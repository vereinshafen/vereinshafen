<?php

namespace Vereinshafen\Core\Security;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Hashes and stores a new administrator password. */
final class AdminPassword
{
    public const int MIN_LENGTH = 12;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    /** @throws InvalidArgumentException when shorter than MIN_LENGTH */
    public function change(Admin $admin, string $newPassword): void
    {
        if (mb_strlen($newPassword) < self::MIN_LENGTH) {
            throw new InvalidArgumentException(sprintf('The password needs at least %d characters.', self::MIN_LENGTH));
        }
        $admin->changePasswordHash($this->hasher->hashPassword($admin, $newPassword));
        $this->entityManager->flush();
    }

    /**
     * @throws NoAdministratorException when the setup has not run
     * @throws InvalidArgumentException when shorter than MIN_LENGTH
     */
    public function reset(string $newPassword): void
    {
        $admin = $this->entityManager->getRepository(Admin::class)->findOneBy([]);
        if ($admin === null) {
            throw new NoAdministratorException('The setup has not created the administrator yet.');
        }
        $this->change($admin, $newPassword);
    }
}
