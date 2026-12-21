<?php

namespace Vereinshafen\Members\SelfService;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Twig\Environment;
use Vereinshafen\Core\Slot\SlotContributorInterface;

/** The dashboard card "Meine Daten" of a member. */
#[AsTaggedItem(priority: 150)]
final readonly class SelfServiceCard implements SlotContributorInterface
{
    public function __construct(private SelfServiceAccess $access, private Environment $twig)
    {
    }

    public function slots(): array
    {
        return ['core.dashboard'];
    }

    public function render(string $slot, array $context): string
    {
        if ($this->access->memberId() === null) {
            return '';
        }

        return $this->twig->render('@Members/self_service/_dashboard_card.html.twig');
    }
}
