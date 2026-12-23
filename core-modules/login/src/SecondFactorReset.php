<?php

namespace Vereinshafen\Login;

use Symfony\Bundle\SecurityBundle\Security;
use Twig\Environment;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\SecondFactor\SecondFactor;
use Vereinshafen\Core\Slot\SlotContributorInterface;
use Vereinshafen\Members\Member\MemberView;

/** The button "Zweiten Faktor zurücksetzen" on the member's page, for holders of the right when the member has a factor (IAM-19). */
final readonly class SecondFactorReset implements SlotContributorInterface
{
    public function __construct(private Security $security, private SecondFactor $secondFactor, private Environment $twig)
    {
    }

    public static function csrfId(int $memberId): string
    {
        return 'login-second-factor-reset-' . $memberId;
    }

    public function slots(): array
    {
        return ['members.member.detail'];
    }

    public function render(string $slot, array $context): string
    {
        $member = $context['member'] ?? null;
        if (!$member instanceof MemberView || !$this->security->isGranted(CoreRights::SECOND_FACTOR_RESET)
            || !$this->secondFactor->has('member:' . $member->id)) {
            return '';
        }

        return $this->twig->render('@Login/member/_second_factor_reset.html.twig', ['member' => $member, 'csrf_id' => self::csrfId($member->id)]);
    }
}
