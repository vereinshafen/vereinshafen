<?php

namespace Vereinshafen\Core\Tests\Security;

use DOMElement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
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
}
