<?php

namespace Vereinshafen\Core\Tests\Menu;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\BackLinks;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** The form and detail pages of the core link back to the page they belong to (UI-10). */
final class BackLinkPagesTest extends ModuleTestCase
{
    use BackLinks;

    /** @return iterable<string, array{Closure(): string, string, bool}> the path of the page, the route it belongs to, whether it is a form */
    public static function pages(): iterable
    {
        yield 'new area > Bereiche' => [static fn(): string => '/system/areas/new', 'core_area_index', true];
        yield 'new role > Rollen' => [static fn(): string => '/system/roles/new', 'core_role_index', true];
        yield 'mail > E-Mail' => [
            static fn(): string => sprintf('/system/mail/%d', self::service(MailService::class)->send(new MailAddress('anna@example.org'), 'Moin', 'Hallo')),
            'core_mail_index',
            false,
        ];
        yield 'failed mails > E-Mail' => [static fn(): string => '/system/mail/failed', 'core_mail_index', false];
        yield 'template > Vorlagen' => [static fn(): string => '/system/mail/templates/alpha.greeting', 'core_mail_template_index', true];
        yield 'uninstall > Module' => [static fn(): string => '/system/modules/beta/uninstall', 'core_module_index', true];
    }

    /** @param Closure(): string $path */
    #[Test]
    #[DataProvider('pages')]
    public function UI_10_CorePagesLinkBack(Closure $path, string $target, bool $form): void
    {
        self::install(on: ['alpha'], off: ['beta']);
        $client = self::createClient();
        AdminFixture::logIn($client);

        $page = $client->request('GET', $path());
        self::assertResponseStatusCodeSame(200);
        $href = self::service(UrlGeneratorInterface::class)->generate($target);
        // Named after the page it leads to, as the menu names that page.
        $menuLink = $page->filter(sprintf('#sidebar-menu a[href="%s"]', $href));
        self::assertGreaterThan(0, $menuLink->count(), 'The menu does not show the page the back link leads to.');
        $label = trim((string) preg_replace('/\s+/u', ' ', $menuLink->first()->text()));

        self::assertBackLink($page, $href, $label);
        if ($form) {
            self::assertCancelLeadsTo($page, $href);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
