<?php

namespace Vereinshafen\Members\Rank;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Members\MembersModule;

/** The list of all ranks with their fee. */
final class RankList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function name(): string
    {
        return 'members.ranks';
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
                new Column('name', 'rank.name', 'r.name', searchable: true, sortable: true),
                new Column('fee', 'rank.fee', 'r.feeCents', property: 'feeCents', sortable: true, template: '@Members/rank/_fee.html.twig'),
            ],
            defaultSort: 'name',
            emptyKey: 'rank.empty',
            rowLink: fn(object $row): string => $this->urls->generate('members_rank_edit', ['id' => $row instanceof Rank ? $row->getId() : 0]),
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('r')->from(Rank::class, 'r');
    }
}
