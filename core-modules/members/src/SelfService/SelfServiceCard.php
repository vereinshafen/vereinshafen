<?php

namespace Vereinshafen\Members\SelfService;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;

/** The dashboard card "Meine Daten" of a member. */
final readonly class SelfServiceCard implements DashboardWidgetInterface
{
    public function __construct(private SelfServiceAccess $access, private Environment $twig, private TranslatorInterface $translator)
    {
    }

    public function key(): string
    {
        return 'members.self_service';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.self_service', [], 'members');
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
        return 150;
    }

    public function render(): string
    {
        if ($this->access->memberId() === null) {
            return '';
        }

        return $this->twig->render('@Members/self_service/_dashboard_card.html.twig');
    }
}
