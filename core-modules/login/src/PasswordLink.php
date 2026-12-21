<?php

namespace Vereinshafen\Login;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Slot\SlotContributorInterface;

/** The entry "Passwort ändern" in the account menu of a logged-in member. */
final readonly class PasswordLink implements SlotContributorInterface
{
    public function __construct(
        private Security $security,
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
        if (!$this->security->getUser() instanceof MemberPrincipal) {
            return '';
        }

        return sprintf(
            '<a href="%s" class="dropdown-item">%s</a>',
            htmlspecialchars($this->urls->generate('login_password')),
            htmlspecialchars($this->translator->trans('layout.account.password', [], 'core')),
        );
    }
}
