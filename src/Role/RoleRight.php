<?php

namespace Vereinshafen\Core\Role;

use Doctrine\ORM\Mapping as ORM;

/** One right of a role; internal to Role. */
#[ORM\Entity]
#[ORM\Table(name: 'core__role_right')]
final class RoleRight
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(inversedBy: 'rights')]
        #[ORM\JoinColumn(name: 'role_id', nullable: false, onDelete: 'CASCADE')]
        private Role $role,
        #[ORM\Id]
        #[ORM\Column(name: 'right_key', length: 190)]
        private string $rightKey,
    ) {
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function getRightKey(): string
    {
        return $this->rightKey;
    }
}
