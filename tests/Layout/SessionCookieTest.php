<?php

namespace Vereinshafen\Tests\Layout;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Process\Process;
use Vereinshafen\Tests\ModulesDirectory;

final class SessionCookieTest extends KernelTestCase
{
    use ModulesDirectory;

    public function testSEC_01(): void
    {
        $secure = self::sessionCookie('https://localhost/');
        $plain = self::sessionCookie('http://localhost/');

        foreach ([$secure, $plain] as $cookie) {
            self::assertTrue($cookie->isHttpOnly());
            self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        }
        self::assertTrue($secure->isSecure());
        self::assertFalse($plain->isSecure());
    }

    /**
     * The session cookie of one request to the URL, handled in a process of
     * its own (tests/Layout/session-request.php).
     */
    private static function sessionCookie(string $url): Cookie
    {
        $process = new Process(['php', __DIR__.'/session-request.php', self::modulesDirectory(), $url], timeout: 60);
        $process->run();
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput());

        $cookies = array_values(array_filter(explode("\n", $process->getOutput())));
        self::assertCount(1, $cookies, $url.":\n".$process->getOutput());

        return Cookie::fromString($cookies[0]);
    }
}
