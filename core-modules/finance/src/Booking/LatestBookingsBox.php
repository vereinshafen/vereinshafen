<?php

namespace Vereinshafen\Finance\Booking;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

/** The box with the five latest readable bookings; empty without finance.read. */
final class LatestBookingsBox implements DashboardWidgetInterface
{
    private const int COUNT = 5;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly FinanceAccess $access,
        private readonly EntityManagerInterface $entityManager,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'finance.latest_bookings';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.latest_bookings', [], 'finance');
    }

    public function size(): DashboardWidgetSize
    {
        return DashboardWidgetSize::Box;
    }

    public function inDefaultSet(): bool
    {
        return false;
    }

    public function defaultOrder(): int
    {
        return 0;
    }

    public function render(): string
    {
        if (!$this->authorization->isGranted(FinanceModule::READ)) {
            return '';
        }

        $query = $this->entityManager->createQueryBuilder()->select('b')->from(Booking::class, 'b');
        $this->access->restrict($query, 'b');
        /** @var list<Booking> $bookings */
        $bookings = $query->orderBy('b.bookedOn', 'DESC')->addOrderBy('b.id', 'DESC')->setMaxResults(self::COUNT)->getQuery()->getResult();

        return $this->twig->render('@Finance/booking/_latest_box.html.twig', ['bookings' => $bookings]);
    }
}
