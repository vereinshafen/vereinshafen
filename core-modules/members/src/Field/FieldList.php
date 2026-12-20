<?php

namespace Vereinshafen\Members\Field;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Members\MembersModule;

/** The list of all custom fields in their order. */
final class FieldList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function name(): string
    {
        return 'members.fields';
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
                new Column('label', 'field.label', 'f.label', searchable: true, sortable: true),
                new Column('type', 'field.type', 'f.type', template: '@Members/field/_type.html.twig'),
                new Column('required', 'field.required', 'f.required', template: '@Members/field/_required.html.twig'),
                new Column('position', 'field.position', 'f.position', sortable: true),
            ],
            defaultSort: 'position',
            rowLink: fn(object $row): string => $this->urls->generate('members_field_edit', ['id' => $row instanceof Field ? $row->getId() : 0]),
            emptyKey: 'field.empty',
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('f')->from(Field::class, 'f');
    }
}
