<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListFilter;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldRepository;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Field\FieldValue;
use Vereinshafen\Members\MembersModule;
use Vereinshafen\Members\Rank\RankRepository;
use Vereinshafen\Members\Status\StatusRepository;

/** The list of all members, also those who left, with the custom fields meant for it. */
final class MemberList implements ListProviderInterface
{
    /** A number with more digits than this is written as text, because a table program would round it. */
    private const int EXACT_DIGITS = 15;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly FieldRepository $fields,
        private readonly StatusRepository $statuses,
        private readonly RankRepository $ranks,
    ) {
    }

    public static function name(): string
    {
        return 'members.members';
    }

    public function access(): string
    {
        return MembersModule::READ;
    }

    public function definition(): ListDefinition
    {
        $columns = [
            new Column('name', 'member.name', 'm.lastName', property: 'lastName', sortable: true, template: '@Members/member/_name.html.twig', exported: false),
            new Column('first_name', 'member.first_name', 'm.firstName', property: 'firstName', listed: false),
            new Column('last_name', 'member.last_name', 'm.lastName', property: 'lastName', listed: false),
            new Column('nickname', 'member.nickname', 'm.nickname', property: 'nickname', listed: false),
            new Column('email', 'member.email', 'm.email', property: 'email', searchable: true, sortable: true),
            new Column('status', 'member.status', 's.name', value: static fn(Member $row): ?string => $row->getStatus()?->getName(), sortable: true, template: '@Members/member/_status.html.twig'),
            new Column('rank', 'member.rank', 'r.name', value: static fn(Member $row): ?string => $row->getRank()?->getName(), sortable: true),
            new Column('joined', 'member.joined_on', 'm.joinedOn', value: static fn(Member $row): ?string => $row->getJoinedOn()?->format('d.m.Y'), exportValue: static fn(Member $row): ?DateTimeImmutable => $row->getJoinedOn(), sortable: true),
            new Column('street', 'member.street', 'm.street', property: 'street', listed: false),
            new Column('postal_code', 'member.postal_code', 'm.postalCode', property: 'postalCode', listed: false),
            new Column('city', 'member.city', 'm.city', property: 'city', listed: false),
            new Column('country', 'member.country', 'm.country', value: static fn(Member $row): ?string => self::countryName($row->getCountry()), listed: false),
            new Column('left', 'member.left_on', 'm.leftOn', value: static fn(Member $row): ?DateTimeImmutable => $row->getLeftOn(), listed: false),
        ];
        $searchFields = ["CONCAT(m.firstName, ' ', m.lastName)", "CONCAT(m.lastName, ' ', m.firstName)", 'm.nickname'];
        foreach ($this->fields->ordered() as $field) {
            $columns[] = $this->customColumn($field);
            if ($field->isInList() && in_array($field->getType(), [FieldType::Text, FieldType::Choice], true)) {
                $searchFields[] = self::alias($field) . '.value';
            }
        }
        $columns[] = new Column('actions', 'member.edit_button', 'm.id', property: 'id', template: '@Members/member/_actions.html.twig', exported: false);

        return new ListDefinition(
            domain: 'members',
            columns: $columns,
            defaultSort: 'name',
            emptyKey: 'member.empty',
            filters: [$this->statusFilter(), $this->rankFilter()],
            searchFields: $searchFields,
            loadRows: $this->loadValues(...),
            exportKey: 'member.export',
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('m', 's', 'r')
            ->from(Member::class, 'm')
            ->leftJoin('m.status', 's')
            ->leftJoin('m.rank', 'r');
        foreach ($this->fields->listed() as $field) {
            $alias = self::alias($field);
            $query->leftJoin(FieldValue::class, $alias, 'WITH', sprintf('%s.member = m AND %s.field = %d', $alias, $alias, $field->getId()));
        }

        return $query;
    }

    private function statusFilter(): ListFilter
    {
        $choices = [];
        foreach ($this->statuses->ordered() as $status) {
            $choices[(string) $status->getId()] = $status->getName();
        }
        $choices['left'] = $this->translator->trans('member.filter.left', [], 'members');

        return new ListFilter('status', 'member.status', 'member.filter.all_status', $choices, static function (QueryBuilder $query, string $value): void {
            $query->setParameter('filter_today', Member::today(), 'date_immutable');
            if ($value === 'left') {
                $query->andWhere('m.leftOn < :filter_today');

                return;
            }
            $query->andWhere('m.status = :filter_status AND (m.leftOn IS NULL OR m.leftOn >= :filter_today)')->setParameter('filter_status', (int) $value);
        });
    }

    private function rankFilter(): ListFilter
    {
        $choices = [];
        foreach ($this->ranks->ordered() as $rank) {
            $choices[(string) $rank->getId()] = $rank->getName();
        }

        return new ListFilter('rank', 'member.rank', 'member.filter.all_ranks', $choices, static function (QueryBuilder $query, string $value): void {
            $query->andWhere('m.rank = :filter_rank')->setParameter('filter_rank', (int) $value);
        });
    }

    private function customColumn(Field $field): Column
    {
        $listed = $field->isInList();
        $type = $field->getType();
        $sort = match ($type) {
            FieldType::Boolean => sprintf("CASE WHEN %s.value IS NULL THEN '0' ELSE %s.value END", self::alias($field), self::alias($field)),
            default => self::alias($field) . '.value',
        };

        return new Column(
            'f' . $field->getId(),
            '',
            $listed ? $sort : 'm.id',
            sortable: $listed && $type !== FieldType::Number,
            listed: $listed,
            label: $field->getLabel(),
            value: fn(Member $row): ?string => $this->shown($field, $row),
            exportValue: fn(Member $row): string|float|DateTimeImmutable|null => $this->exported($field, $row),
        );
    }

    /** As the page shows it. */
    private function shown(Field $field, Member $row): ?string
    {
        $value = $row->value($field)->value;

        return match (true) {
            $value === null => null,
            is_bool($value) => $this->yesNo($value),
            $value instanceof DateTimeImmutable => $value->format('d.m.Y'),
            $field->getType() === FieldType::Number => str_replace('.', ',', $value),
            default => $value,
        };
    }

    private function exported(Field $field, Member $row): string|float|DateTimeImmutable|null
    {
        $value = $row->value($field)->value;
        if ($field->getType() !== FieldType::Number || !is_string($value)) {
            return $value instanceof DateTimeImmutable ? $value : $this->shown($field, $row);
        }
        $digits = strlen(ltrim(str_replace(['-', '.'], '', $value), '0'));

        return $digits > self::EXACT_DIGITS ? str_replace('.', ',', $value) : (float) $value;
    }

    private function yesNo(bool $value): string
    {
        return $this->translator->trans($value ? 'member.yes' : 'member.no', [], 'members');
    }

    /**
     * Loads the custom values of all these members in one query.
     *
     * @param list<object> $rows
     */
    private function loadValues(array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $this->entityManager->createQuery('SELECT m, v FROM ' . Member::class . ' m LEFT JOIN m.values v WHERE m IN (:rows)')
            ->setParameter('rows', $rows)
            ->getResult();
    }

    private static function alias(Field $field): string
    {
        return 'v' . $field->getId();
    }

    private static function countryName(?string $code): ?string
    {
        return $code !== null && Countries::exists($code) ? Countries::getName($code, 'de') : $code;
    }
}
