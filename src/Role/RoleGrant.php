<?php

namespace Vereinshafen\Core\Role;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Core\Area\Area;

#[ORM\Entity]
#[ORM\Table(name: 'core__role_grant')]
#[ORM\Index(name: 'idx_core__role_grant_principal', columns: ['principal_key'])]
final class RoleGrant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'role_id', nullable: false, onDelete: 'CASCADE')]
        private Role $role,
        #[ORM\Column(name: 'principal_key', length: 190)]
        private string $principalKey,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'area_id', nullable: true)]
        private ?Area $area,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function getPrincipalKey(): string
    {
        return $this->principalKey;
    }

    public function getArea(): ?Area
    {
        return $this->area;
    }
}
