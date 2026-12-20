<?php

namespace Vereinshafen\Example;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;

/** The list of all notes, newest first. */
final class NoteList implements ListProviderInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public static function name(): string
    {
        return 'example.notes';
    }

    public function access(): string
    {
        return ExampleModule::USE;
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'example',
            columns: [
                new Column('text', 'note.text', 'n.text', searchable: true, sortable: true),
                new Column('createdAt', 'note.created', 'n.createdAt', sortable: true, template: '@Example/_created.html.twig'),
            ],
            defaultSort: '-createdAt',
            emptyKey: 'note.empty',
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('n')->from(Note::class, 'n');
    }
}
