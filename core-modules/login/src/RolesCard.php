<?php

namespace Vereinshafen\Login;

use Symfony\Bundle\SecurityBundle\Security;
use Twig\Environment;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Core\Slot\SlotContributorInterface;
use Vereinshafen\Members\Member\MemberView;

/** The card "Rollen" on the member's page, for whoever may grant at least one role (ROLE-06). */
final class RolesCard implements SlotContributorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly RoleGranting $granting,
        private readonly AreaRepository $areas,
        private readonly LoginAccess $access,
        private readonly Environment $twig,
    ) {
    }

    public function slots(): array
    {
        return ['members.member.detail'];
    }

    public function render(string $slot, array $context): string
    {
        $member = $context['member'] ?? null;
        $actor = $this->security->getUser();
        if (!$member instanceof MemberView || !$actor instanceof PrincipalInterface) {
            return '';
        }
        $options = $this->granting->grantable($actor);
        if ($options === []) {
            return '';
        }

        $all = false;
        $ids = [];
        foreach ($options as $option) {
            $all = $all || $option->areas->isAll();
            $ids = [...$ids, ...$option->areas->ids()];
        }
        $areas = array_values(array_filter($this->areas->active(), static fn($area): bool => $all || in_array($area->getId(), $ids, true)));
        $grants = $this->granting->grantsOf('member:' . $member->id);
        $revocable = [];
        foreach ($grants as $grant) {
            $revocable[(int) $grant->getId()] = $this->granting->mayRevoke($actor, $grant);
        }

        return $this->twig->render('@Login/member/_roles.html.twig', [
            'member' => $member,
            'grants' => $grants,
            'options' => $options,
            'areas' => $areas,
            'all_areas' => $all,
            'revocable' => $revocable,
            'no_email' => trim((string) $member->email) === '',
            'switch_off' => !$this->access->enabled(),
        ]);
    }
}
