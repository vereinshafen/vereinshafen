<?php

namespace Vereinshafen\Core\Role;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RoleRepository::class)]
#[ORM\Table(name: 'core_role')]
final class Role
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** @var Collection<int, RoleRight> */
    #[ORM\OneToMany(mappedBy: 'role', targetEntity: RoleRight::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $rights;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
    ) {
        $this->rights = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    /** @return list<string> stored right keys, sorted */
    public function rightKeys(): array
    {
        $keys = array_map(static fn (RoleRight $right): string => $right->getRightKey(), $this->rights->toArray());
        sort($keys);

        return $keys;
    }

    public function addRightKey(string $key): void
    {
        if (!\in_array($key, $this->rightKeys(), true)) {
            $this->rights->add(new RoleRight($this, $key));
        }
    }

    public function removeRightKey(string $key): void
    {
        foreach ($this->rights as $right) {
            if ($right->getRightKey() === $key) {
                $this->rights->removeElement($right);
            }
        }
    }
}
