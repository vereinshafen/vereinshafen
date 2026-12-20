<?php

namespace Vereinshafen\MassMail;

use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Vereinshafen\Core\Slot\SlotContributorInterface;

/** The box "Letzte Serienmails" on the dashboard, for those who may send mass mails. */
#[AsTaggedItem(priority: 100)]
final class LatestMailingsBox implements SlotContributorInterface
{
    private const int SHOWN = 3;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly LatestMailings $latestMailings,
        private readonly Environment $twig,
    ) {
    }

    public function slots(): array
    {
        return ['core.dashboard.boxes'];
    }

    public function render(string $slot, array $context): string
    {
        if ($slot !== 'core.dashboard.boxes') {
            throw new LogicException(sprintf('Unexpected slot "%s".', $slot));
        }
        if (!$this->authorization->isGranted(MassMailModule::SEND)) {
            return '';
        }

        return $this->twig->render('@MassMail/_dashboard_box.html.twig', ['mailings' => $this->latestMailings->latest(self::SHOWN)]);
    }
}
