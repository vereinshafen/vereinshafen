<?php

namespace Vereinshafen\Fixture\Alpha;

use LogicException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Vereinshafen\Core\Slot\SlotContributorInterface;

final class AlphaSlots implements SlotContributorInterface
{
    public function __construct(private readonly AuthorizationCheckerInterface $authorization)
    {
    }

    public function slots(): array
    {
        return ['core.dashboard', 'core.dashboard.boxes'];
    }

    public function render(string $slot, array $context): string
    {
        if (!$this->authorization->isGranted(AlphaModule::USE)) {
            return '';
        }

        return match ($slot) {
            'core.dashboard' => '<div class="col-sm-6 col-xl-3" id="alpha-card"><div class="card">Alpha</div></div>',
            'core.dashboard.boxes' => '<div class="col-lg-4" id="alpha-box"><div class="card">Alpha</div></div>',
            default => throw new LogicException(sprintf('Unexpected slot "%s".', $slot)),
        };
    }
}
