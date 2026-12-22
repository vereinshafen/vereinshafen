<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Listing\BulkAction;
use Vereinshafen\Core\Listing\BulkResult;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListFilter;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Core\Listing\ListSelection;

/**
 * The list of the tests with a bulk action, registered only in the test
 * environment: the areas that are not archived, readable with
 * TestRightProvider::READ, with the filter "odd" (odd ids) and a bulk action
 * for TestRightProvider::MANAGE. The handler records what it got and reports
 * every selected id as changed and one left out for "Grund A".
 */
final class BulkTestList implements ListProviderInterface
{
    public const string NAME = 'core.test_bulk';
    public const string CHANGED = '%count% Bereiche geändert.';
    public const string LEFT_OUT = '%count% nicht geändert: %reasons%';

    /** @var list<array{ids: list<int>, data: mixed}> every run of the handler */
    public array $calls = [];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public static function name(): string
    {
        return self::NAME;
    }

    public function access(): string
    {
        return TestRightProvider::READ;
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'test',
            columns: [new Column('name', 'area.name', 'a.name', searchable: true, sortable: true)],
            defaultSort: 'name',
            filters: [
                new ListFilter('odd', 'Ungerade', 'Alle', ['yes' => 'Ungerade'], static function (QueryBuilder $queryBuilder, string $value): void {
                    $queryBuilder->andWhere('MOD(a.id, 2) = 1');
                }),
            ],
            bulk: new BulkAction(
                labelKey: 'Mehrere ändern',
                right: TestRightProvider::MANAGE,
                formType: BulkTestType::class,
                handler: $this->handle(...),
                changedKey: self::CHANGED,
                leftOutKey: self::LEFT_OUT,
            ),
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Area::class, 'a')
            ->andWhere('a.archivedAt IS NULL');
    }

    private function handle(ListSelection $selection, mixed $data): BulkResult
    {
        $ids = $selection->ids();
        $this->calls[] = ['ids' => $ids, 'data' => $data];

        return new BulkResult(count($ids), ['Grund A' => 1]);
    }
}

/**
 * The fields of the bar of the test list: one select. Loaded with the list above.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class BulkTestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('choice', ChoiceType::class, [
            'label' => 'Wert',
            'choices' => ['Eins' => 'one', 'Zwei' => 'two'],
            'required' => false,
            'placeholder' => 'unverändert',
        ]);
    }
}
