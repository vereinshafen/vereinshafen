<?php

namespace Vereinshafen\Fixture\Alpha;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Core\Area\Area;

#[ORM\Entity]
#[ORM\Table(name: 'alpha__item')]
#[ORM\Index(name: 'idx_alpha__item_name', columns: ['name'])]
#[ORM\Index(name: 'idx_alpha__item_area', columns: ['area_id'])]
final class Item
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'area_id', nullable: true)]
        private ?Area $area = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getArea(): ?Area
    {
        return $this->area;
    }
}
