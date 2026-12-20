<?php

namespace Vereinshafen\Finance;

use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Access\AccessControl;
use Vereinshafen\Core\Access\AreaSelection;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingPart;

/** What the logged-in account may read and book, by area. */
final class FinanceAccess
{
    public function __construct(
        private readonly Security $security,
        private readonly AccessControl $access,
        private readonly AreaRepository $areas,
    ) {
    }

    public function readable(): AreaSelection
    {
        return $this->selection(FinanceModule::READ);
    }

    /**
     * @param list<int> $areaIds
     *
     * @throws AccessDeniedException unless finance.book is held for each
     */
    public function assertMayBook(array $areaIds): void
    {
        $bookable = $this->selection(FinanceModule::BOOK);
        foreach ($areaIds as $areaId) {
            if (!$bookable->contains($areaId)) {
                throw new AccessDeniedException('finance.book is missing for area ' . $areaId);
            }
        }
    }

    /** The area of the account and of every part. */
    public function mayBook(Booking $booking): bool
    {
        $bookable = $this->selection(FinanceModule::BOOK);
        foreach ($this->areaIdsOf($booking) as $areaId) {
            if (!$bookable->contains($areaId)) {
                return false;
            }
        }

        return true;
    }

    public function mayRead(Booking $booking): bool
    {
        $readable = $this->readable();
        foreach ($this->areaIdsOf($booking) as $areaId) {
            if ($readable->contains($areaId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Active areas with finance.book, by name, plus $also.
     *
     * @param list<Area> $also
     *
     * @return list<Area>
     */
    public function bookableAreas(array $also = []): array
    {
        $bookable = $this->selection(FinanceModule::BOOK);
        $areas = array_values(array_filter($this->areas->active(), static fn(Area $area): bool => $bookable->contains((int) $area->getId())));
        foreach ($also as $area) {
            if (!in_array($area, $areas, true)) {
                $areas[] = $area;
            }
        }
        usort($areas, static fn(Area $a, Area $b): int => strcmp($a->getName(), $b->getName()));

        return $areas;
    }

    /** Adds the condition for the readable bookings; $alias is the booking in the query (EXISTS, E84). */
    public function restrict(QueryBuilder $query, string $alias): void
    {
        $readable = $this->readable();
        if ($readable->isAll()) {
            return;
        }
        $part = $alias . '_rp';
        $account = $alias . '_ra';
        $parameter = $alias . '_readable';
        $query
            ->andWhere(sprintf(
                'EXISTS (SELECT 1 FROM %s %s WHERE %s.booking = %s AND IDENTITY(%s.area) IN (:%s))'
                . ' OR EXISTS (SELECT 1 FROM %s %s WHERE %s = %s.account AND IDENTITY(%s.area) IN (:%s))',
                BookingPart::class,
                $part,
                $part,
                $alias,
                $part,
                $parameter,
                Account::class,
                $account,
                $account,
                $alias,
                $account,
                $parameter,
            ))
            ->setParameter($parameter, $readable->ids());
    }

    /** @return list<int> */
    private function areaIdsOf(Booking $booking): array
    {
        $ids = [];
        if ($booking->getAccount() !== null) {
            $ids[] = (int) $booking->getAccount()->getArea()->getId();
        }
        foreach ($booking->getParts() as $part) {
            $ids[] = (int) $part->getArea()->getId();
        }

        return array_values(array_unique($ids));
    }

    private function selection(string $right): AreaSelection
    {
        $user = $this->security->getUser();

        return $user instanceof PrincipalInterface ? $this->access->areasFor($user, $right) : AreaSelection::only([]);
    }
}
