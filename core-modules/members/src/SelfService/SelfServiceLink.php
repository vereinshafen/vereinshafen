<?php

namespace Vereinshafen\Members\SelfService;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Slot\SlotContributorInterface;

/** The entry "Meine Daten" in the account menu of a member. */
final readonly class SelfServiceLink implements SlotContributorInterface
{
    public function __construct(
        private SelfServiceAccess $access,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    public function slots(): array
    {
        return ['core.account_menu'];
    }

    public function render(string $slot, array $context): string
    {
        if ($this->access->memberId() === null) {
            return '';
        }

        return sprintf(
            '<a href="%s" class="dropdown-item">%s</a>',
            htmlspecialchars($this->urls->generate('members_me')),
            htmlspecialchars($this->translator->trans('self_service.entry', [], 'members')),
        );
    }
}
