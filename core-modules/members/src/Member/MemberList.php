<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListFilter;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Members\Field\CustomValue;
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
        private readonly AuthorizationCheckerInterface $authorization,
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
        $requiredFields = array_values(array_filter($this->fields->ordered(), static fn(Field $field): bool => $field->isRequired() && $field->getType() !== FieldType::Boolean));
        $columns = [
            new Column('name', 'member.name', 'm.lastName', value: static fn(Member $row): bool => !$row->hasLeft() && self::lacksValue($row, $requiredFields), sortable: true, template: '@Members/member/_name.html.twig', exported: false),
            new Column('first_name', 'member.first_name', 'm.firstName', property: 'firstName', listed: false),
            new Column('last_name', 'member.last_name', 'm.lastName', property: 'lastName', listed: false),
            new Column('nickname', 'member.nickname', 'm.nickname', property: 'nickname', listed: false),
            new Column('email', 'member.email', 'm.email', property: 'email', searchable: true, sortable: true),
            new Column('status', 'member.status', 's.name', value: static fn(Member $row): ?string => $row->getStatus()?->getName(), sortable: true, template: '@Members/member/_status.html.twig'),
            new Column('rank', 'member.rank', 'r.name', value: static fn(Member $row): ?string => $row->getRank()?->getName(), sortable: true),
            new Column('joined', 'member.joined_on', 'p.joinedOn', value: static fn(Member $row): ?DateTimeImmutable => $row->getJoinedOn(), sortable: true, template: '@Members/member/_joined.html.twig'),
            new Column('street', 'member.street', 'm.street', property: 'street', listed: false),
            new Column('postal_code', 'member.postal_code', 'm.postalCode', property: 'postalCode', listed: false),
            new Column('city', 'member.city', 'm.city', property: 'city', listed: false),
            new Column('country', 'member.country', 'm.country', value: static fn(Member $row): ?string => self::countryName($row->getCountry()), listed: false),
            new Column('left', 'member.left_on', 'p.leftOn', value: static fn(Member $row): ?DateTimeImmutable => $row->getLeftOn(), listed: false),
            new Column('earlier', 'member.earlier_periods', 'm.id', value: static fn(Member $row): ?string => self::earlierPeriods($row), listed: false),
        ];
        $searchFields = ["CONCAT(m.firstName, ' ', m.lastName)", "CONCAT(m.lastName, ' ', m.firstName)", 'm.nickname'];
        foreach ($this->fields->ordered() as $field) {
            $columns[] = $this->customColumn($field);
            if ($field->isInList() && in_array($field->getType(), [FieldType::Text, FieldType::Choice], true)) {
                $searchFields[] = self::alias($field) . '.value';
            }
        }
        if ($this->authorization->isGranted(MembersModule::WRITE)) {
            $columns[] = new Column('actions', 'member.actions', 'm.id', property: 'id', template: '@Members/member/_actions.html.twig', exported: false, action: true);
        }

        return new ListDefinition(
            domain: 'members',
            columns: $columns,
            defaultSort: 'name',
            emptyKey: 'member.empty',
            filters: $requiredFields === [] ? [$this->statusFilter(), $this->rankFilter()] : [$this->statusFilter(), $this->rankFilter(), $this->missingRequiredFilter()],
            searchFields: $searchFields,
            loadRows: $this->loadRelated(...),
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
        MemberRepository::joinLatestPeriod($query);
        foreach ($this->fields->listed() as $field) {
            $alias = self::alias($field);
            // @phpstan-ignore vereinshafen.queryText (the alias and the number of a field of the member form; %d is an integer, and no value of a member is in the text)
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
                $query->andWhere('p.leftOn < :filter_today');

                return;
            }
            $query->andWhere('m.status = :filter_status AND (p.leftOn IS NULL OR p.leftOn >= :filter_today)')->setParameter('filter_status', (int) $value);
        });
    }

    private function missingRequiredFilter(): ListFilter
    {
        return new ListFilter('missing_required', 'member.missing_required.label', 'member.missing_required.all', ['1' => $this->translator->trans('member.missing_required.mark', [], 'members')], static function (QueryBuilder $query): void {
            MemberRepository::restrictToMissingRequired($query);
        });
    }

    /** @param list<Field> $required */
    private static function lacksValue(Member $member, array $required): bool
    {
        foreach ($required as $field) {
            if ($member->value($field)->value === null) {
                return true;
            }
        }

        return false;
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
            sortable: $listed,
            sortField: $listed && $type === FieldType::Number ? self::alias($field) . '.numberValue' : null,
            listed: $listed,
            label: $field->getLabel(),
            template: '@Members/field/_value.html.twig',
            value: static fn(Member $row): CustomValue => $row->value($field),
            exportValue: fn(Member $row): string|float|DateTimeImmutable|null => $this->exported($field, $row),
        );
    }

    private function exported(Field $field, Member $row): string|float|DateTimeImmutable|null
    {
        $value = $row->value($field)->value;
        if (is_bool($value)) {
            return $this->translator->trans($value ? 'member.yes' : 'member.no', [], 'members');
        }
        if ($field->getType() !== FieldType::Number || !is_string($value)) {
            return $value;
        }
        $digits = strlen(ltrim(str_replace(['-', '.'], '', $value), '0'));

        return $digits > self::EXACT_DIGITS ? str_replace('.', ',', $value) : (float) $value;
    }

    /**
     * Loads the custom values and the periods of all these members, each in a query of its own: joined together
     * they would multiply.
     *
     * @param list<object> $rows
     */
    private function loadRelated(array $rows): void
    {
        if ($rows === []) {
            return;
        }
        foreach (['values', 'periods'] as $relation) {
            $this->entityManager->createQuery('SELECT m, x FROM ' . Member::class . ' m LEFT JOIN m.' . $relation . ' x WHERE m IN (:rows)')
                ->setParameter('rows', $rows)
                ->getResult();
        }
    }

    /** All periods but the latest, oldest first: "01.03.2010–31.12.2015; 01.01.2018–30.06.2020". */
    private static function earlierPeriods(Member $member): ?string
    {
        $periods = $member->getPeriods();
        array_pop($periods);
        $text = implode('; ', array_map(static fn(Period $period): string => $period->getJoinedOn()->format('d.m.Y') . '–' . ($period->getLeftOn()?->format('d.m.Y') ?? ''), $periods));

        return $text === '' ? null : $text;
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
