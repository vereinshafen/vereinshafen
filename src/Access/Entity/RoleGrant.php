<?php

namespace Vereinshafen\Access\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Vereinshafen\Access\Repository\RoleGrantRepository;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\User\Entity\User;

#[ORM\Entity(repositoryClass: RoleGrantRepository::class)]
#[ORM\Table(name: 'role_grant')]
#[UniqueEntity(fields: ['user', 'role', 'area'], message: 'grant.taken', ignoreNull: false, errorPath: 'area')]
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
        private Role $role,
        #[ORM\ManyToOne]
        private ?Area $area = null
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function getArea(): ?Area
    {
        return $this->area;
    }
}
