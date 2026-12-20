<?php

namespace Vereinshafen\Members\Status;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Members\MembersModule;

/** The list of all statuses by position. */
final class StatusList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function name(): string
    {
        return 'members.statuses';
    }

    public function access(): string
    {
        return MembersModule::WRITE;
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'members',
            columns: [
                new Column('name', 'status.name', 's.name', searchable: true, sortable: true),
                new Column('position', 'status.position', 's.position', sortable: true),
            ],
            defaultSort: 'position',
            rowLink: fn(object $row): string => $this->urls->generate('members_status_edit', ['id' => $row instanceof Status ? $row->getId() : 0]),
            emptyKey: 'status.empty',
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('s')->from(Status::class, 's');
    }
}
