<?php

namespace Vereinshafen\Core\Role;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RoleRepository::class)]
#[ORM\Table(name: 'core__role')]
final class Role
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** @var Collection<int, RoleRight> */
    #[ORM\OneToMany(mappedBy: 'role', targetEntity: RoleRight::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $rights;

    #[ORM\Column(name: 'grants_all', type: 'boolean', options: ['default' => false])]
    private bool $grantsAll = false;

    #[ORM\Column(name: 'second_factor_required', type: 'boolean', options: ['default' => false])]
    private bool $secondFactorRequired = false;

    /** @var Collection<int, Role> */
    #[ORM\ManyToMany(targetEntity: Role::class)]
    #[ORM\JoinTable(name: 'core__role_grantable')]
    #[ORM\JoinColumn(name: 'role_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'grantable_role_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $grantableRoles;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
    ) {
        $this->rights = new ArrayCollection();
        $this->grantableRoles = new ArrayCollection();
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
        $keys = array_map(static fn(RoleRight $right): string => $right->getRightKey(), $this->rights->toArray());
        sort($keys);

        return $keys;
    }

    public function addRightKey(string $key): void
    {
        if (!in_array($key, $this->rightKeys(), true)) {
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

    public function grantsAll(): bool
    {
        return $this->grantsAll;
    }

    public function isSecondFactorRequired(): bool
    {
        return $this->secondFactorRequired;
    }

    public function setSecondFactorRequired(bool $required): void
    {
        $this->secondFactorRequired = $required;
    }

    /** @return list<Role> the roles named for granting, by name */
    public function grantableRoles(): array
    {
        $roles = $this->grantableRoles->toArray();
        usort($roles, static fn(Role $a, Role $b): int => strcmp($a->getName(), $b->getName()));

        return $roles;
    }

    /**
     * Replaces the selection; $roles is ignored when $all is true.
     *
     * @param list<Role> $roles
     */
    public function setGrantable(bool $all, array $roles): void
    {
        $this->grantsAll = $all;
        $this->grantableRoles->clear();
        if (!$all) {
            foreach ($roles as $role) {
                if (!$this->grantableRoles->contains($role)) {
                    $this->grantableRoles->add($role);
                }
            }
        }
    }
}
