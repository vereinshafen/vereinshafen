<?php

namespace Vereinshafen\Core\Security;

use Doctrine\ORM\EntityManagerInterface;
use Vereinshafen\Core\Mail\MailAddress;

/** The address of the one administrator, for notices to them. */
final readonly class AdministratorContact
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** @throws NoAdministratorException when the installation has no administrator yet */
    public function address(): MailAddress
    {
        $admin = $this->entityManager->find(Admin::class, 1) ?? throw new NoAdministratorException();

        return new MailAddress($admin->getEmail(), $admin->getUsername());
    }
}
