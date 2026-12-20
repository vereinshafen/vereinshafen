<?php

namespace Vereinshafen\Core\Tests\Dashboard;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

final class DashboardTest extends ModuleTestCase
{
    #[Test]
    public function UI_05_GreetsAndShowsContributions(): void
    {
        self::install(on: ['alpha']);
        $client = self::createClient();
        $settings = self::getContainer()->get(Settings::class);
        self::assertInstanceOf(Settings::class, $settings);
        $settings->set('club.name', 'Segelverein Nordwind');
        $admin = AdminFixture::logIn($client);

        $page = $client->request('GET', '/')->filter('main');
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(sprintf('Moin %s, das steht im Segelverein Nordwind an.', $admin->displayName()), $page->text());
        foreach (['cards' => '#alpha-card', 'boxes' => '#alpha-box'] as $row => $contribution) {
            self::assertCount(1, $page->filter($contribution), sprintf('"%s" is not there once.', $contribution));
            self::assertCount(1, $page->filter(sprintf('[data-dashboard="%s"] %s', $row, $contribution)), sprintf('"%s" does not stand in the row "%s".', $contribution, $row));
        }
        self::assertSame(['cards', 'boxes'], $page->filter('[data-dashboard]')->extract(['data-dashboard']));
    }

    #[Test]
    public function UI_05_NothingPending(): void
    {
        self::install(on: ['alpha']);
        $client = self::createClient();
        AdminFixture::logIn($client);
        $account = new TestPrincipal('member:1');

        $account->during($client, static fn() => $client->request('GET', '/'));
        self::assertResponseStatusCodeSame(200);
        $page = $client->getCrawler()->filter('main');
        self::assertStringContainsString(sprintf('Moin %s.', $account->displayName()), $page->text());
        self::assertStringContainsString('Zurzeit steht nichts an.', $page->text());
        self::assertCount(0, $page->filter('[data-dashboard]'), 'A row is there although nothing stands in it.');
    }
}
