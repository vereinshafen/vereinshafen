<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;

/** The dashboard card with the number of failed and stuck mails; empty without core.mail.manage. */
final class FailedMailsCard implements DashboardWidgetInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly FailedMailList $failed,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'core.failed_mails';
    }

    public function label(): string
    {
        return $this->translator->trans('mail.widget.failed_label', [], 'core');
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
        if (!$this->authorization->isGranted('core.mail.manage')) {
            return '';
        }

        $count = (int) $this->failed->queryBuilder()->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();

        return $this->twig->render('mail/_dashboard_card.html.twig', ['id' => 'failed-mails', 'kind' => 'failed', 'count' => $count, 'route' => 'core_mail_failed']);
    }
}
