<?php

namespace Vereinshafen\MassMail;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;

/** The box "Letzte Serienmails" on the dashboard, for those who may send mass mails. */
final class LatestMailingsBox implements DashboardWidgetInterface
{
    private const int SHOWN = 3;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly LatestMailings $latestMailings,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'mass_mail.latest_mailings';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.latest_mailings', [], 'mass_mail');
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
        return 100;
    }

    public function render(): string
    {
        if (!$this->authorization->isGranted(MassMailModule::SEND)) {
            return '';
        }

        return $this->twig->render('@MassMail/_dashboard_box.html.twig', ['mailings' => $this->latestMailings->latest(self::SHOWN)]);
    }
}
