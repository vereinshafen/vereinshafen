<?php

namespace Vereinshafen\Core\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Vereinshafen\Core\Security\PrincipalInterface;

/** An account of the tests that is not the administrator, with the key it is given. */
final class TestPrincipal implements PrincipalInterface, UserInterface
{
    /** @param non-empty-string $key */
    public function __construct(private readonly string $key)
    {
    }

    /**
     * Runs a request of the client as this account. Only the administrator can
     * log in so far: log it in with the client before every call, the account
     * then takes its place before the controller is reached. The client keeps
     * its kernel from then on.
     *
     * @param callable(): mixed $request
     */
    public function during(KernelBrowser $client, callable $request): void
    {
        $client->disableReboot();
        $dispatcher = $client->getContainer()->get('event_dispatcher');
        Assert::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $tokens = $client->getContainer()->get('security.token_storage');
        Assert::assertInstanceOf(TokenStorageInterface::class, $tokens);

        $kept = null;
        $listener = function (RequestEvent $event) use ($tokens, &$kept): void {
            if ($event->isMainRequest()) {
                $kept ??= $tokens->getToken();
                $tokens->setToken(new UsernamePasswordToken($this, AdminFixture::FIREWALL, $this->getRoles()));
            }
        };
        // The firewall listens with priority 8.
        $dispatcher->addListener(KernelEvents::REQUEST, $listener, 7);
        // The firewall stores the token in the session after the response; the access check of the next request of this
        // account could not reload it, so the session keeps the token it had.
        $forget = static function (ResponseEvent $event) use (&$kept): void {
            if ($event->isMainRequest() && $kept !== null && $event->getRequest()->hasSession()) {
                $event->getRequest()->getSession()->set('_security_' . AdminFixture::FIREWALL, serialize($kept));
            }
        };
        $dispatcher->addListener(KernelEvents::RESPONSE, $forget, -10);
        try {
            $request();
        } finally {
            $dispatcher->removeListener(KernelEvents::REQUEST, $listener);
            $dispatcher->removeListener(KernelEvents::RESPONSE, $forget);
        }
    }

    public function key(): string
    {
        return $this->key;
    }

    public function displayName(): string
    {
        return $this->key;
    }

    public function isAdministrator(): bool
    {
        return false;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        return $this->key;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }
}
