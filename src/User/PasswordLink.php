<?php

namespace Vereinshafen\User;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\LoginLink\Exception\InvalidLoginLinkExceptionInterface;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;
use Vereinshafen\User\Entity\User;

/**
 * Makes and reads the links of invitation and forgotten password.
 */
final class PasswordLink
{
    public const int INVITATION_LIFETIME = 7 * 24 * 3600;
    public const int FORGOTTEN_LIFETIME = 3600;

    public function __construct(
        #[Autowire(service: 'app.password_link_handler')]
        private readonly LoginLinkHandlerInterface $handler,
        #[Autowire(env: 'APP_URL')]
        private readonly string $appUrl
    ) {
    }

    /**
     * The absolute link to /password/new, starting with APP_URL, with or without a request.
     */
    public function create(User $user, int $lifetime): string
    {
        return $this->handler->createLoginLink($user, Request::create($this->appUrl), $lifetime)->getUrl();
    }

    /**
     * The user of a valid link in the request; null for a missing, tampered, expired or used one.
     */
    public function consume(Request $request): ?User
    {
        try {
            $user = $this->handler->consumeLoginLink($request);
        } catch (InvalidLoginLinkExceptionInterface) {
            return null;
        }

        return $user instanceof User ? $user : null;
    }
}
