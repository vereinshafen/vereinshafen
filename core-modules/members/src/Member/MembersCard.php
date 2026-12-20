<?php

namespace Vereinshafen\Members\Member;

use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Vereinshafen\Core\Slot\SlotContributorInterface;
use Vereinshafen\Members\MembersModule;

/** The members card of the dashboard; empty without the right to view members. */
#[AsTaggedItem(priority: 200)]
final class MembersCard implements SlotContributorInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly MemberDirectory $directory,
        private readonly Environment $twig,
    ) {
    }

    public function slots(): array
    {
        return ['core.dashboard'];
    }

    public function render(string $slot, array $context): string
    {
        if ($slot !== 'core.dashboard') {
            throw new LogicException(sprintf('Unexpected slot "%s".', $slot));
        }
        if (!$this->authorization->isGranted(MembersModule::READ)) {
            return '';
        }

        return $this->twig->render('@Members/member/_dashboard_card.html.twig', ['counts' => $this->directory->counts()]);
    }
}
