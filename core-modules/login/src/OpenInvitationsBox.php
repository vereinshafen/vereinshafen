<?php

namespace Vereinshafen\Login;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\Member\MemberNotFoundException;
use Vereinshafen\Members\MembersModule;

/** The box "Offene Einladungen" on the dashboard, for whoever may grant a role (IAM-15). */
final class OpenInvitationsBox implements DashboardWidgetInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly RoleGranting $granting,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly MemberDirectory $directory,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'login.open_invitations';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.open_invitations', [], 'login');
    }

    public function size(): DashboardWidgetSize
    {
        return DashboardWidgetSize::Box;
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
        $actor = $this->security->getUser();
        if (!$actor instanceof PrincipalInterface || !$this->authorization->isGranted(MembersModule::READ)
            || $this->granting->grantable($actor) === []) {
            return '';
        }

        return $this->twig->render('@Login/_open_invitations_box.html.twig', ['invitations' => $this->open()]);
    }

    /** @return list<array{member: \Vereinshafen\Members\Member\MemberView, expiresAt: DateTimeImmutable}> soonest expiry first */
    private function open(): array
    {
        $now = DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new DateTimeZone('UTC'));
        $tokens = $this->entityManager->createQuery(
            'SELECT t FROM ' . Token::class . ' t WHERE t.purpose = :purpose AND t.usedAt IS NULL AND t.expiresAt > :now ORDER BY t.expiresAt DESC, t.id DESC',
        )->setParameter('purpose', TokenPurpose::Invitation->value)->setParameter('now', $now)->getResult();

        $newest = [];
        foreach ($tokens as $token) {
            $newest[$token->getMemberId()] ??= $token;
        }
        $rows = [];
        foreach ($newest as $memberId => $token) {
            $issued = $token->getExpiresAt()->modify('-' . ltrim(TokenPurpose::Invitation->lifetime(), '+'));
            $setAt = $this->entityManager->find(Account::class, $memberId)?->getPasswordSetAt();
            if ($setAt !== null && $setAt >= $issued) {
                continue;
            }
            try {
                $rows[] = ['member' => $this->directory->get($memberId), 'expiresAt' => $token->getExpiresAt()];
            } catch (MemberNotFoundException) {
            }
        }
        usort($rows, static fn(array $a, array $b): int => $a['expiresAt'] <=> $b['expiresAt']);

        return $rows;
    }
}
