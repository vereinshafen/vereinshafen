<?php

namespace Vereinshafen\Core\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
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

        $listener = function (RequestEvent $event) use ($tokens): void {
            if ($event->isMainRequest()) {
                $tokens->setToken(new UsernamePasswordToken($this, AdminFixture::FIREWALL, $this->getRoles()));
            }
        };
        // The firewall listens with priority 8.
        $dispatcher->addListener(KernelEvents::REQUEST, $listener, 7);
        try {
            $request();
        } finally {
            $dispatcher->removeListener(KernelEvents::REQUEST, $listener);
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
