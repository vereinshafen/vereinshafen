<?php

namespace Vereinshafen\Core\Role;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;

/** The list of all roles for the administrator. */
final class RoleList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function name(): string
    {
        return 'core.roles';
    }

    public function access(): string
    {
        return 'core.roles.manage';
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'core',
            columns: [
                new Column('name', 'role.name', 'r.name', searchable: true, sortable: true),
            ],
            defaultSort: 'name',
            rowLink: fn(object $row): string => $this->urls->generate('core_role_edit', ['id' => $row instanceof Role ? $row->getId() : 0])
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('r')->from(Role::class, 'r');
    }
}
