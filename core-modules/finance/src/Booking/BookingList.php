<?php

namespace Vereinshafen\Finance\Booking;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\Listing\BulkAction;
use Vereinshafen\Core\Listing\BulkResult;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListFilter;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Core\Listing\ListSelection;
use Vereinshafen\Finance\Account\AccountRepository;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryRepository;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Receipt\Receipt;

/** The bookings that lie in the readable areas, newest first; the parts of a page are loaded once. */
final class BookingList implements ListProviderInterface
{
    /** @var array<int, true> the bookings of the page that have a receipt; read from the table, not from a collection that may be loaded already */
    private array $withReceipt = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
        private readonly FinanceAccess $access,
        private readonly AccountRepository $accounts,
        private readonly AreaRepository $areas,
        private readonly CategoryRepository $categories,
        private readonly BookingService $service,
    ) {
    }

    public static function name(): string
    {
        return 'finance.bookings';
    }

    public function access(): string
    {
        return FinanceModule::READ;
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'finance',
            columns: [
                new Column('date', 'booking.booked_on', 'b.bookedOn', property: 'bookedOn', sortable: true, template: '@Finance/booking/_date.html.twig'),
                new Column('party', 'booking.party', 'b.counterparty', value: static fn(Booking $row): Booking => $row, searchable: true, sortable: true, sortField: 'shown_party', template: '@Finance/booking/_party.html.twig'),
                new Column('area', 'booking.area', 'b.id', value: static fn(Booking $row): string => self::areaNames($row)),
                new Column('category', 'booking.category', 'b.id', value: static fn(Booking $row): array => self::category($row), template: '@Finance/booking/_category.html.twig'),
                new Column('hint', 'booking.hint', 'b.kind', value: fn(Booking $row): array => ['booking' => $row, 'no_receipt' => $row->getKind() === BookingKind::Regular && !isset($this->withReceipt[(int) $row->getId()]) && BookingHints::exemption($row) === null, 'no_category' => BookingHints::applies($row, BookingHint::NoCategory)], template: '@Finance/booking/_hint.html.twig'),
                new Column('amount', 'booking.amount', 'b.amountCents', value: static fn(Booking $row): int => $row->getKind() === BookingKind::AreaTransfer ? max([0, ...array_map(static fn(BookingPart $part): int => $part->getAmountCents(), $row->getParts())]) : $row->getAmountCents(), template: '@Finance/booking/_list_amount.html.twig'),
            ],
            defaultSort: '-date',
            rowLink: fn(object $row): string => $this->urls->generate('finance_booking_show', ['id' => $row instanceof Booking ? $row->getId() : 0]),
            emptyKey: 'booking.empty',
            filters: [$this->accountFilter(), $this->areaFilter(), $this->yearFilter(), $this->hintFilter()],
            searchFields: ['b.purpose'],
            loadRows: $this->loadParts(...),
            bulk: new BulkAction(
                labelKey: 'booking.bulk.apply',
                right: FinanceModule::BOOK,
                formType: BookingBulkType::class,
                handler: $this->changeMany(...),
                changedKey: 'booking.bulk.changed',
                leftOutKey: 'booking.bulk.left_out',
                formOptions: ['categories' => $this->categories->active(), 'areas' => $this->access->bookableAreas()],
            ),
        );
    }

    private function changeMany(ListSelection $selection, mixed $data): BulkResult
    {
        /** @var array{category: ?Category, area: ?Area} $data */
        $result = $this->service->changeMany($selection->ids(), $data['category']?->getId(), $data['area']?->getId());
        $leftOut = [];
        foreach ($result->leftOut as $reason => $count) {
            $leftOut[$this->translator->trans('booking.bulk.reason.' . $reason, [], 'finance')] = $count;
        }

        return new BulkResult($result->changed, $leftOut);
    }

    public function queryBuilder(): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()->select('b', "COALESCE(NULLIF(b.counterparty, ''), b.purpose) AS HIDDEN shown_party")->from(Booking::class, 'b');
        $this->access->restrict($query, 'b');

        return $query;
    }

    private function accountFilter(): ListFilter
    {
        $choices = [];
        foreach ($this->accounts->inAreas($this->access->readable()) as $account) {
            $choices[(string) $account->getId()] = $account->getName();
        }

        return new ListFilter('account', 'booking.filter.account', 'booking.filter.all_accounts', $choices, static function (QueryBuilder $query, string $value): void {
            $query->andWhere('b.account = :filter_account')->setParameter('filter_account', (int) $value);
        });
    }

    private function areaFilter(): ListFilter
    {
        $readable = $this->access->readable();
        $choices = [];
        foreach ($this->areas->active() as $area) {
            if ($readable->contains((int) $area->getId())) {
                $choices[(string) $area->getId()] = $area->getName();
            }
        }

        return new ListFilter('area', 'booking.filter.area', 'booking.filter.all_areas', $choices, static function (QueryBuilder $query, string $value): void {
            $query->andWhere(sprintf('EXISTS (SELECT 1 FROM %s fp WHERE fp.booking = b AND IDENTITY(fp.area) = :filter_area)', BookingPart::class))->setParameter('filter_area', (int) $value);
        });
    }

    private function yearFilter(): ListFilter
    {
        $query = $this->entityManager->createQueryBuilder()->select('MIN(b.bookedOn) AS earliest', 'MAX(b.bookedOn) AS latest')->from(Booking::class, 'b');
        $this->access->restrict($query, 'b');
        $range = $query->getQuery()->getSingleResult();
        $choices = [];
        if (is_array($range) && isset($range['earliest'], $range['latest'])) {
            for ($year = (int) substr((string) $range['latest'], 0, 4); $year >= (int) substr((string) $range['earliest'], 0, 4); --$year) {
                $choices[(string) $year] = (string) $year;
            }
        }

        return new ListFilter('year', 'booking.filter.year', 'booking.filter.all_years', $choices, static function (QueryBuilder $query, string $value): void {
            $query->andWhere('b.bookedOn >= :filter_from AND b.bookedOn <= :filter_to')
                ->setParameter('filter_from', new DateTimeImmutable($value . '-01-01'), 'date_immutable')
                ->setParameter('filter_to', new DateTimeImmutable($value . '-12-31'), 'date_immutable');
        });
    }

    private function hintFilter(): ListFilter
    {
        $choices = [
            'transfer' => $this->translator->trans('booking.filter.transfers', [], 'finance'),
            BookingHint::NoReceipt->value => $this->translator->trans('booking.filter.no_receipt', [], 'finance'),
            BookingHint::NoCategory->value => $this->translator->trans('booking.filter.no_category', [], 'finance'),
        ];

        return new ListFilter('hint', 'booking.filter.hint', 'booking.filter.all_hints', $choices, static function (QueryBuilder $query, string $value): void {
            $hint = BookingHint::tryFrom($value);
            if ($hint !== null) {
                BookingHints::restrict($query, 'b', $hint);

                return;
            }
            $query->andWhere('b.kind IN (:filter_kinds)')->setParameter('filter_kinds', [BookingKind::Transfer->value, BookingKind::AreaTransfer->value]);
        });
    }

    /** Each area once, in the order of the parts. */
    private static function areaNames(Booking $booking): string
    {
        $names = [];
        foreach ($booking->getParts() as $part) {
            $names[$part->getArea()->getName()] = true;
        }

        return implode(', ', array_map(strval(...), array_keys($names)));
    }

    /** @return array{count: int, name: ?string} the name is that of the only part's category */
    private static function category(Booking $booking): array
    {
        $parts = $booking->getParts();

        return ['count' => count($parts), 'name' => count($parts) === 1 ? $parts[0]->getCategory()?->getName() : null];
    }

    /**
     * Loads the parts of all bookings of the page into them, and finds those with a receipt, one query each.
     *
     * @param list<object> $rows
     */
    private function loadParts(array $rows): void
    {
        $ids = [];
        foreach ($rows as $row) {
            if ($row instanceof Booking) {
                $ids[] = (int) $row->getId();
            }
        }
        if ($ids === []) {
            return;
        }
        $this->entityManager->createQueryBuilder()
            ->select('b', 'p', 'ar', 'c')->from(Booking::class, 'b')->join('b.parts', 'p')->join('p.area', 'ar')->leftJoin('p.category', 'c')
            ->where('b.id IN (:ids)')->setParameter('ids', $ids)
            ->orderBy('p.id')
            ->getQuery()->getResult();
        $this->withReceipt = [];
        $booked = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(r.booking) AS booking')->distinct()->from(Receipt::class, 'r')
            ->where('IDENTITY(r.booking) IN (:ids)')->setParameter('ids', $ids)
            ->getQuery()->getSingleColumnResult();
        foreach ($booked as $id) {
            $this->withReceipt[(int) $id] = true;
        }
    }
}
