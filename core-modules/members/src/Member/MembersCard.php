<?php

namespace Vereinshafen\Members\Member;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;
use Vereinshafen\Members\MembersModule;

/** The members card of the dashboard; empty without the right to view members. */
final class MembersCard implements DashboardWidgetInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly MemberDirectory $directory,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'members.members';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.members', [], 'members');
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
        return 200;
    }

    public function render(): string
    {
        if (!$this->authorization->isGranted(MembersModule::READ)) {
            return '';
        }

        return $this->twig->render('@Members/member/_dashboard_card.html.twig', ['counts' => $this->directory->counts()]);
    }
}
