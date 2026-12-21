<?php

namespace Vereinshafen\Login;

use Symfony\Bundle\SecurityBundle\Security;
use Twig\Environment;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Core\Slot\SlotContributorInterface;
use Vereinshafen\Members\Member\MemberView;

/** The button "Einladung senden" on the member's page, for whoever may grant a role (IAM-04). */
final readonly class InvitationAction implements SlotContributorInterface
{
    public function __construct(
        private Security $security,
        private RoleGranting $granting,
        private LoginAccess $access,
        private Environment $twig,
    ) {
    }

    public static function csrfId(int $memberId): string
    {
        return 'login-invitation-' . $memberId;
    }

    public function slots(): array
    {
        return ['members.member.actions'];
    }

    public function render(string $slot, array $context): string
    {
        $member = $context['member'] ?? null;
        $actor = $this->security->getUser();
        if (!$member instanceof MemberView || !$actor instanceof PrincipalInterface
            || $this->granting->grantable($actor) === [] || !$this->access->mayLogIn($member)) {
            return '';
        }

        return $this->twig->render('@Login/member/_invitation.html.twig', ['member' => $member, 'csrf_id' => self::csrfId($member->id)]);
    }
}
