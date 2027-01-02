<?php

namespace Vereinshafen\Access\Entity;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Access\Repository\RoleGrantRepository;
use Vereinshafen\User\Entity\User;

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
