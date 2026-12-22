<?php

namespace Vereinshafen\Core\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;

/** The dashboard card with the number of queued mails and those being sent; empty without core.mail.manage. */
final class WaitingMailsCard implements DashboardWidgetInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly EntityManagerInterface $entityManager,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'core.waiting_mails';
    }

    public function label(): string
    {
        return $this->translator->trans('mail.widget.waiting_label', [], 'core');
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

        $cutOff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-' . MailMessage::STUCK_SECONDS . ' seconds');
        $count = (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from(MailMessage::class, 'm')
            ->where('m.state = :queued OR (m.state = :sending AND m.claimedAt >= :cutOff)')
            ->setParameter('queued', MailState::Queued->value)
            ->setParameter('sending', MailState::Sending->value)
            ->setParameter('cutOff', $cutOff, 'datetime_immutable')
            ->getQuery()->getSingleScalarResult();

        return $this->twig->render('mail/_dashboard_card.html.twig', ['id' => 'waiting-mails', 'kind' => 'waiting', 'count' => $count, 'route' => 'core_mail_index']);
    }
}
