<?php

namespace Vereinshafen\Members\Status;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'members__status')]
#[ORM\UniqueConstraint(name: 'uniq_members__status_name', columns: ['name'])]
final class Status
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(type: 'integer')]
        private int $position,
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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function update(string $name, int $position): void
    {
        $this->name = $name;
        $this->position = $position;
    }
}
