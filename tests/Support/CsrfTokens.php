<?php

namespace Vereinshafen\Core\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** CSRF tokens of the session of a test client, as a form of the application would carry them. */
final class CsrfTokens
{
    /**
     * Opens $page with the client (it must answer 200) and takes the token
     * $id of the session while the request runs.
     */
    public static function of(KernelBrowser $client, string $id, string $page = '/'): string
    {
        $client->disableReboot();
        $value = null;
        $listener = static function () use ($client, $id, &$value): void {
            $tokens = $client->getContainer()->get(CsrfTokenManagerInterface::class);
            Assert::assertInstanceOf(CsrfTokenManagerInterface::class, $tokens);
            $value ??= $tokens->getToken($id)->getValue();
        };
        $dispatcher = $client->getContainer()->get(EventDispatcherInterface::class);
        Assert::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::CONTROLLER, $listener);
        try {
            $client->request('GET', $page);
        } finally {
            $dispatcher->removeListener(KernelEvents::CONTROLLER, $listener);
            $client->enableReboot();
        }
        Assert::assertSame(200, $client->getResponse()->getStatusCode(), sprintf('The page %s did not answer 200.', $page));
        Assert::assertIsString($value);

        return $value;
    }
}
