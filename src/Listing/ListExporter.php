<?php

namespace Vereinshafen\Core\Listing;

use DateTimeImmutable;
use LogicException;
use Stringable;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Spreadsheet\SpreadsheetWriter;

#[Autoconfigure(public: true)]
final class ListExporter
{
    public function __construct(
        private readonly ListQuery $query,
        private readonly SpreadsheetWriter $writer,
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Every match of the list in its order, one sheet.
     *
     * @param array<array-key, mixed> $filters
     *
     * @return string path of a temporary .xlsx file; the caller deletes it
     */
    public function export(ListProviderInterface $list, string $search, string $sort, array $filters): string
    {
        $definition = $list->definition();
        if ($definition->exportKey === null) {
            throw new LogicException('The list has no export.');
        }
        $columns = array_values(array_filter($definition->columns, static fn(Column $column): bool => $column->exported));

        $rows = $this->query->all($definition, $list->queryBuilder(), $search, $sort, $filters);
        $definition->loadRows?->__invoke($rows);

        $header = array_map(
            fn(Column $column): string => $column->label ?? $this->translator->trans($column->labelKey, [], $definition->domain),
            $columns,
        );
        $sheet = mb_substr($this->translator->trans($definition->exportKey, [], $definition->domain), 0, 31);

        return $this->writer->write($sheet, $header, $this->lines($rows, $columns));
    }

    /**
     * @param list<object> $rows
     * @param list<Column> $columns
     *
     * @return iterable<list<string|int|float|DateTimeImmutable|null>>
     */
    private function lines(array $rows, array $columns): iterable
    {
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $column) {
                $value = $column->exportValue !== null
                    ? ($column->exportValue)($row)
                    : ($column->value !== null ? ($column->value)($row) : $this->propertyAccessor->getValue($row, $column->property ?? $column->name));
                $line[] = match (true) {
                    $value === null, is_string($value), is_int($value), is_float($value), $value instanceof DateTimeImmutable => $value,
                    $value instanceof Stringable => (string) $value,
                    default => throw new LogicException(sprintf('Column "%s" has a value of type %s, which the export cannot write.', $column->name, get_debug_type($value))),
                };
            }
            yield $line;
        }
    }
}
