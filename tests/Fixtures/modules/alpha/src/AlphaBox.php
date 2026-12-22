<?php

namespace Vereinshafen\Fixture\Alpha;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;

final class AlphaBox implements DashboardWidgetInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'alpha.box';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.box', [], 'alpha');
    }

    public function size(): DashboardWidgetSize
    {
        return DashboardWidgetSize::Box;
    }

    public function inDefaultSet(): bool
    {
        return true;
    }

    public function defaultOrder(): int
    {
        return 0;
    }

    public function render(): string
    {
        if (!$this->authorization->isGranted(AlphaModule::USE)) {
            return '';
        }

        return '<div class="col-lg-4" id="alpha-box"><div class="card">Alpha</div></div>';
    }
}
