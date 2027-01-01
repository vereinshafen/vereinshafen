<?php

namespace Vereinshafen\User;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;
use Vereinshafen\User\Entity\User;

/** How a user is called on a page. */
final class UserTwigExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /** "Administrator" (translated) or the e-mail address, as plain text that Twig escapes. */
    #[AsTwigFunction('user_name')]
    public function name(User $user): string
    {
        return $user->isAdministrator() ? $this->translator->trans('user.administrator') : $user->getEmail();
    }
}
