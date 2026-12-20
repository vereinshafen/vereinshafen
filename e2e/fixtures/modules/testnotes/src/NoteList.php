<?php

namespace Vereinshafen\Fixture\TestNotes;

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
        return 'testnotes.notes';
    }

    public function access(): string
    {
        return TestnotesModule::USE;
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'testnotes',
            columns: [
                new Column('text', 'note.text', 'n.text', searchable: true, sortable: true),
                new Column('createdAt', 'note.created', 'n.createdAt', sortable: true, template: '@Testnotes/_created.html.twig'),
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
