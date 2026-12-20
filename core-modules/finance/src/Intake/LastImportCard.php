<?php

namespace Vereinshafen\Finance\Intake;

use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Vereinshafen\Core\Slot\SlotContributorInterface;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountRepository;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

/** The dashboard card of the latest import; empty without finance.read. */
#[AsTaggedItem(priority: 100)]
final class LastImportCard implements SlotContributorInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly FinanceAccess $access,
        private readonly AccountRepository $accounts,
        private readonly IntakeRepository $intakes,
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

        $ids = array_map(
            static fn(Account $account): int => (int) $account->getId(),
            $this->accounts->inAreas($this->access->readable()),
        );
        $intake = $this->intakes->latest($ids);

        return $this->twig->render('@Finance/intake/_dashboard_card.html.twig', [
            'intake' => $intake,
            'count' => $intake === null ? 0 : $this->intakes->newBookings((int) $intake->getId()),
            'day' => $intake?->getCreatedAt()->setTimezone(new DateTimeZone('Europe/Berlin')),
        ]);
    }
}
