<?php

namespace Vereinshafen\Core\Tests\Slot;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/** The slots core.login and core.notice, filled by the fixture module notice. */
final class PageSlotsTest extends ModuleTestCase
{
    private const string LOGIN_FORM = '//form[.//input[@name="_password"]]';
    private const string LOGIN_BLOCK = '//div[@id="notice-login"]';
    private const string NOTICE = '//div[@id="notice-banner"]';
    private const string FRAME_BODY = '//main[@id="content"]//div[contains(concat(" ", normalize-space(@class), " "), " page-body ")]/div[contains(concat(" ", normalize-space(@class), " "), " container-xl ")]';
    private const string CARD_BODY = '//main[@id="content"]//div[contains(concat(" ", normalize-space(@class), " "), " card-body ")]';

    #[Test]
    public function MOD_26_LoginBlockBelowTheForm(): void
    {
        self::install(on: ['notice']);
        $client = self::createClient();
        AdminFixture::create($client);

        $page = $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        self::assertCount(1, $page->filterXPath(self::LOGIN_BLOCK), 'The block of the module is not on the login page once.');
        self::assertSame('Neu hier? Frag den Vorstand nach einem Zugang.', trim($page->filterXPath(self::LOGIN_BLOCK)->text()));
        self::assertCount(1, $page->filterXPath(self::LOGIN_FORM . '/following::div[@id="notice-login"]'), 'The block does not come after the login form.');
        self::assertCount(1, $page->filterXPath(self::LOGIN_FORM . '/following::hr[following::div[@id="notice-login"]]'), 'No line sets the block off from the form.');
    }

    #[Test]
    public function MOD_26_LoginPageUnchangedWithoutModule(): void
    {
        self::install(on: [], off: ['notice']);
        $client = self::createClient();
        AdminFixture::create($client);

        $page = $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        self::assertCount(1, $page->filterXPath(self::LOGIN_FORM), 'The login form itself is gone.');
        self::assertCount(0, $page->filterXPath(self::LOGIN_BLOCK), 'The block is there although the module is off.');
        self::assertCount(0, $page->filterXPath(self::LOGIN_FORM . '/following::hr'), 'A separating line is there without a block.');
    }

    /** @return iterable<string, array{string, bool, string}> page => path, logged in as administrator, the element that holds the content */
    public static function pages(): iterable
    {
        yield 'dashboard for a logged-in administrator' => ['/', true, self::FRAME_BODY];
        yield 'login page for a visitor' => ['/login', false, self::CARD_BODY];
    }

    #[Test]
    #[DataProvider('pages')]
    public function MOD_27_NoticeAboveEveryPage(string $path, bool $loggedIn, string $holder): void
    {
        self::install(on: ['notice']);
        $client = self::createClient();
        $loggedIn ? AdminFixture::logIn($client) : AdminFixture::create($client);

        $page = $client->request('GET', $path);
        self::assertResponseIsSuccessful();

        self::assertCount(1, $page->filterXPath(self::NOTICE), 'The notice of the module is not on the page once.');
        self::assertSame('Am Samstag ist der Hafen gesperrt.', trim($page->filterXPath(self::NOTICE)->text()));
        self::assertCount(1, $page->filterXPath($holder), 'The element that holds the page content is not there once.');
        self::assertCount(1, $page->filterXPath($holder . '/*[1][@id="notice-banner"]'), 'The notice is not the first thing above the page content.');
        self::assertGreaterThan(0, $page->filterXPath($holder . '/div[@id="notice-banner"]/following-sibling::*')->count(), 'No page content follows the notice.');
        if (!$loggedIn) {
            self::assertCount(1, $page->filterXPath(self::NOTICE . '/following::form[.//input[@name="_password"]]'), 'The notice does not come before the login form.');
        }
    }

    #[Test]
    public function MOD_27_NoNoticeWithoutModule(): void
    {
        self::install(on: [], off: ['notice']);
        $client = self::createClient();
        $admin = AdminFixture::create($client);

        self::assertNoNotice($client->request('GET', '/login'), 'login page');

        $client->loginUser($admin, AdminFixture::FIREWALL);
        self::assertNoNotice($client->request('GET', '/'), 'dashboard');
    }

    private static function assertNoNotice(Crawler $page, string $name): void
    {
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filterXPath(self::NOTICE), sprintf('The %s shows the notice although the module is off.', $name));
    }
}
