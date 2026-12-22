<?php

namespace Vereinshafen\Fixture\Alpha;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;

final class AlphaExtraCard implements DashboardWidgetInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'alpha.extra';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.extra', [], 'alpha');
    }

    public function size(): DashboardWidgetSize
    {
        return DashboardWidgetSize::Card;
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
        if (!$this->authorization->isGranted(AlphaModule::USE)) {
            return '';
        }

        return '<div class="col-sm-6 col-xl-3" id="alpha-extra"><div class="card">Alpha extra</div></div>';
    }
}
