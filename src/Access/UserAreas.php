<?php

namespace Vereinshafen\Access;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Vereinshafen\Area\Entity\Area;

/** The areas in which the current user holds a right; the voter decides for each. */
final class UserAreas
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationCheckerInterface $authorizationChecker
    ) {
    }

    /** @return list<Area> the areas, archived included, in which the current user holds the right; by name */
    public function all(string $right): array
    {
        $areas = $this->entityManager->getRepository(Area::class)->findBy([], ['name' => 'ASC']);

        return array_values(array_filter(
            $areas,
            fn (Area $area): bool => $this->authorizationChecker->isGranted($right, $area)
        ));
    }

    /** @return list<Area> all() without the archived ones, for the choices of a form */
    public function active(string $right): array
    {
        return array_values(array_filter($this->all($right), static fn (Area $area): bool => !$area->isArchived()));
    }
}
