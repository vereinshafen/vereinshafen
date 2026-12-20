<?php

namespace Vereinshafen\Finance\Booking;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Vereinshafen\Core\Slot\SlotContributorInterface;
use Vereinshafen\Finance\FinanceModule;

/** The dashboard card of the bookings without a receipt; empty without finance.read. */
#[AsTaggedItem(priority: 300)]
final class NoReceiptCard implements SlotContributorInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly BookingHints $hints,
        private readonly Environment $twig,
    ) {
    }

    public function slots(): array
    {
        return ['core.dashboard'];
    }

    public function render(string $slot, array $context): string
    {
        if (!$this->authorization->isGranted(FinanceModule::READ)) {
            return '';
        }

        return $this->twig->render('@Finance/booking/_dashboard_card.html.twig', ['hint' => BookingHint::NoReceipt, 'count' => $this->hints->countReadable(BookingHint::NoReceipt)]);
    }
}
