<?php

namespace Vereinshafen\Core\Access;

use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * A page or Live Component that names no right and is neither public nor
 * login_only. Answered 403 for every account, the administrator included;
 * a visitor is still sent to /login by the firewall (SEC-05).
 */
final class NoRightNamedException extends AccessDeniedException
{
    public static function forRoute(string $name): self
    {
        return new self(sprintf('The route "%s" names no right.', $name));
    }

    public static function forComponent(string $name): self
    {
        return new self(sprintf('The Live Component "%s" names no right.', $name));
    }
}
