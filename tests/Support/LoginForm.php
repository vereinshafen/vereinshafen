<?php

namespace Vereinshafen\Core\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The login page as a user sees it: submits the login form and tells
 * whether a client's session is logged in.
 */
final class LoginForm
{
    private const int MAX_REDIRECTS = 5;

    /** Submits the login form and returns the page it leads to. */
    public static function submit(KernelBrowser $client, string $login, string $password): Crawler
    {
        $page = $client->request('GET', '/login');
        Assert::assertSame(200, $client->getResponse()->getStatusCode(), 'The login page does not answer.');
        $form = $page->filter('input[name="_username"]')->closest('form');
        Assert::assertNotNull($form, 'The login page has no login form.');

        $client->submit($form->form(), ['_username' => $login, '_password' => $password]);

        return self::followRedirects($client);
    }

    /** Follows at most a few redirects, so a redirect loop fails instead of hanging. */
    public static function followRedirects(KernelBrowser $client): Crawler
    {
        $crawler = $client->getCrawler();
        for ($hops = 0; $client->getResponse()->isRedirection(); ++$hops) {
            Assert::assertLessThan(self::MAX_REDIRECTS, $hops, 'Too many redirects.');
            $crawler = $client->followRedirect();
        }

        return $crawler;
    }

    /**
     * Whether the client's session is logged in: the start page does not send
     * it to the login.
     *
     * @phpstan-impure
     */
    public static function isLoggedIn(KernelBrowser $client): bool
    {
        $client->request('GET', '/');
        $response = $client->getResponse();

        return $response->isRedirection()
            ? !str_contains((string) $response->headers->get('Location'), '/login')
            : $response->isSuccessful();
    }
}
