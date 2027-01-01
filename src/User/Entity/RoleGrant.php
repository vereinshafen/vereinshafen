<?php

namespace Vereinshafen\User\Entity;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\User\Repository\RoleGrantRepository;

#[ORM\Entity(repositoryClass: RoleGrantRepository::class)]
#[ORM\Table(name: 'role_grant')]
class RoleGrant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Role $role
    ) {
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getRole(): Role
    {
        return $this->role;
    }
}
