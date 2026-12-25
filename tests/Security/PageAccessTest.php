<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Fixture\Build\BuildModule;
use Vereinshafen\Fixture\Careless\CarelessModule;

/** The core refuses a page that names no right, and a page that needs only the login says so (SEC-05, SEC-11). */
final class PageAccessTest extends LoginTestCase
{
    protected static function modules(): array
    {
        return ['members', 'login', 'careless', 'build'];
    }

    /** @return iterable<string, array{string}> */
    public static function pagesWithoutRight(): iterable
    {
        yield 'attribute route' => ['/careless/open'];
        yield 'invokable controller' => ['/careless/invokable'];
        yield 'YAML route to TemplateController' => ['/careless/template'];
        yield 'a right only for POST requested with GET' => ['/careless/post'];
    }

    #[Test]
    #[DataProvider('pagesWithoutRight')]
    public function SEC_05_PageWithoutRightRefused(string $path): void
    {
        // The member holds the right of the module too: the page still names none.
        $member = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org');
        $role = AccessFixture::role(self::getContainer(), 'Sorglos', [CarelessModule::USE]);
        AccessFixture::grant(self::getContainer(), $role, self::key($member), null);

        $this->client->restart();
        $this->client->request('GET', $path);
        self::assertResponseRedirects('/login', null, 'A visitor is not sent to the login.');

        $this->logInAdmin();
        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(403, 'The administrator reaches a page that names no right.');

        $this->logIn('svea@example.org');
        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(403, 'A member reaches a page that names no right.');
    }

    /** @return iterable<string, array{string, string|null}> path, the page a surplus slash is sent to */
    public static function loginOnlyPages(): iterable
    {
        yield 'the dashboard' => ['/', null];
        yield 'the same page reached through the redirect of a surplus slash' => ['/login/password/', '/login/password'];
    }

    #[Test]
    #[DataProvider('loginOnlyPages')]
    public function SEC_05_LoginOnlyPageAnswers(string $path, ?string $redirect): void
    {
        $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org');
        $this->logIn('svea@example.org');

        $this->client->request('GET', $path);
        if ($redirect !== null) {
            self::assertResponseStatusCodeSame(301, 'The surplus slash is not redirected.');
            self::assertResponseRedirects($redirect);
            $this->client->followRedirect();
        }
        self::assertResponseStatusCodeSame(200, 'An account with only the login right does not reach a login_only page.');
    }

    #[Test]
    public function SEC_11_ModuleBuildNeedsLogin(): void
    {
        $member = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org');
        $role = AccessFixture::role(self::getContainer(), 'Bau', [BuildModule::USE]);
        AccessFixture::grant(self::getContainer(), $role, self::key($member), null);

        $this->client->restart();
        $this->client->request('GET', '/build/hello');
        self::assertResponseRedirects('/login', null, 'A page under /build/ skips the login.');

        $this->logIn('svea@example.org');
        $this->client->request('GET', '/build/hello');
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Hello from build', (string) $this->client->getResponse()->getContent());
    }
}
