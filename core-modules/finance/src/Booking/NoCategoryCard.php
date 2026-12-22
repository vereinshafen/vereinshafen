<?php

namespace Vereinshafen\Finance\Booking;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;
use Vereinshafen\Finance\FinanceModule;

/** The dashboard card of the bookings without a category; empty without finance.read. */
final class NoCategoryCard implements DashboardWidgetInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly BookingHints $hints,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'finance.no_category';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.no_category', [], 'finance');
    }

    public function size(): DashboardWidgetSize
    {
        return DashboardWidgetSize::Card;
    }

    public function inDefaultSet(): bool
    {
        return true;
    }

    public function defaultOrder(): int
    {
        return 400;
    }

    public function render(): string
    {
        if (!$this->authorization->isGranted(FinanceModule::READ)) {
            return '';
        }

        return $this->twig->render('@Finance/booking/_dashboard_card.html.twig', ['hint' => BookingHint::NoCategory, 'count' => $this->hints->countReadable(BookingHint::NoCategory)]);
    }
}
