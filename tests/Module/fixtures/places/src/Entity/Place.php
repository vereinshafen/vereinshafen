<?php

namespace Vereinshafen\Ablage\Entity;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Area\Api\BelongsToAreaInterface;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\User\Entity\User;

#[ORM\Entity]
#[ORM\Table(name: 'places_place')]
class Place implements BelongsToAreaInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Area $area;

    #[ORM\ManyToOne]
    private ?User $keeper;

    #[ORM\ManyToOne]
    private ?Role $keeperRole;

    public function __construct(string $name, Area $area, ?User $keeper = null, ?Role $keeperRole = null)
    {
        $this->name = $name;
        $this->area = $area;
        $this->keeper = $keeper;
        $this->keeperRole = $keeperRole;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getArea(): Area
    {
        return $this->area;
    }
}
