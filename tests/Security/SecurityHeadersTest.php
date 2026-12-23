<?php

namespace Vereinshafen\Core\Tests\Security;

use DOMElement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AdminFixture;

final class SecurityHeadersTest extends WebTestCase
{
    /** @return iterable<string, array{bool}> whether the request comes over HTTPS */
    public static function requests(): iterable
    {
        yield 'secure' => [true];
        yield 'plain' => [false];
    }

    #[Test]
    #[DataProvider('requests')]
    public function SEC_02_PagesCarrySecurityHeaders(bool $secure): void
    {
        $client = self::createClient();
        AdminFixture::create($client);

        $client->request('GET', '/login', server: $secure ? ['HTTPS' => 'on'] : []);

        self::assertResponseIsSuccessful();
        $headers = $client->getResponse()->headers;
        self::assertSame('SAMEORIGIN', $headers->get('X-Frame-Options'));
        self::assertStringContainsString("frame-ancestors 'self'", (string) $headers->get('Content-Security-Policy'), 'The policy does not keep the page out of foreign frames.');
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertSame('same-origin', $headers->get('Referrer-Policy'));
        self::assertFalse($headers->has('X-Powered-By'), 'The page names the PHP version.');
        if ($secure) {
            self::assertStringContainsString('max-age=', (string) $headers->get('Strict-Transport-Security'), 'The secure page asks for no HTTPS-only access.');
        } else {
            self::assertFalse($headers->has('Strict-Transport-Security'), 'The plain page asks for HTTPS-only access.');
        }
    }

    #[Test]
    public function SEC_02_PagesLoadNoRemoteScript(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);

        $page = $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        $scripts = $page->filter('script');
        self::assertGreaterThan(0, $scripts->count(), 'The login page has no scripts at all.');
        foreach ($scripts as $script) {
            self::assertInstanceOf(DOMElement::class, $script);
            $source = $script->getAttribute('src');
            self::assertDoesNotMatchRegularExpression('~^\s*(https?:)?//~i', $source, 'The page loads a script from another server.');
            self::assertDoesNotMatchRegularExpression('~https?://~i', (string) $script->textContent, 'A script of the page loads from another server.');
        }
    }

    #[Test]
    public function MOD_29_ScriptPolicyMatchesThePage(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);

        $page = $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        $policy = self::policy((string) $client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertArrayHasKey('script-src', $policy, 'The policy does not limit scripts.');
        self::assertCount(1, $policy['script-src'], 'The script rule allows more than the key of the page.');
        self::assertSame(1, preg_match("~^'nonce-([^']+)'$~", $policy['script-src'][0], $match), 'The script rule holds no key of the page.');
        $nonce = $match[1] ?? '';
        self::assertContains("'self'", $policy['default-src'] ?? [], "The policy has no default-src 'self'.");
        self::assertSame(["'none'"], $policy['object-src'] ?? [], "The policy has no object-src 'none'.");
        self::assertSame(["'self'"], $policy['base-uri'] ?? [], "The policy has no base-uri 'self'.");
        self::assertContains("'self'", $policy['frame-ancestors'] ?? [], "The policy has no frame-ancestors 'self'.");
        foreach ($policy['style-src'] ?? [] as $source) {
            self::assertStringNotContainsString("'nonce-", $source, 'The style rule holds a key, which switches inline styles off.');
        }

        $inline = $page->filter('script')->reduce(static fn(Crawler $script): bool => $script->attr('src') === null);
        self::assertGreaterThan(0, $page->filter('script[type="importmap"]')->count(), 'The page has no import map.');
        foreach ($inline as $script) {
            self::assertInstanceOf(DOMElement::class, $script);
            self::assertSame($nonce, $script->getAttribute('nonce'), 'An inline script of the page does not carry the key of the policy.');
        }
        $meta = $page->filter('meta[name="csp-nonce"]');
        self::assertCount(1, $meta, 'The page does not name its key in <meta name="csp-nonce">.');
        self::assertSame($nonce, $meta->attr('content'));

        $client->request('GET', '/login');
        $again = self::policy((string) $client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertNotSame($policy['script-src'], $again['script-src'] ?? [], 'A second request gets the same key.');
    }

    /** @return array<string, list<string>> directive => its sources */
    private static function policy(string $header): array
    {
        $policy = [];
        foreach (explode(';', $header) as $directive) {
            $parts = preg_split('/\s+/', trim($directive)) ?: [];
            if ($parts === [] || $parts[0] === '') {
                continue;
            }
            $policy[strtolower(array_shift($parts))] = $parts;
        }

        return $policy;
    }
}
