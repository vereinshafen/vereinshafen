<?php

namespace Vereinshafen\Core\Tests\Dashboard;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Tests\Support\AccessFixture;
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

    #[Test]
    public function UI_09_ArrangeOnTheDashboard(): void
    {
        self::install(on: ['alpha']);
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);

        $page = $client->request('GET', '/')->filter('main');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['alpha.card'], self::widgetsIn('cards', $page));
        self::assertSame(['alpha.box'], self::widgetsIn('boxes', $page));
        self::assertCount(0, $page->filter('[data-widget="alpha.extra"]'), 'A widget outside the default set is shown.');

        $editing = $client->click($page->selectLink('Anpassen')->link());
        self::assertResponseStatusCodeSame(200);
        $offered = $editing->filter('select[name="widget"] option[value="alpha.extra"]');
        self::assertCount(1, $offered, 'The editing view does not offer "alpha.extra".');
        self::assertNotSame('', trim($offered->text()), 'The offered widget has no label.');

        self::post($client, 'add', ['widget' => 'alpha.extra']);
        self::post($client, 'alpha.box/remove');
        self::post($client, 'alpha.extra/up');

        $client->restart();
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $page = $client->request('GET', '/')->filter('main');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['alpha.extra', 'alpha.card'], self::widgetsIn('cards', $page), 'The arrangement is not remembered.');
        self::assertCount(0, $page->filter('[data-widget="alpha.box"]'), 'The removed widget is shown again.');

        $container = $client->getContainer();
        AccessFixture::grant($container, AccessFixture::role($container, 'Alpha', ['alpha.use']), 'member:1', null);
        $account = new TestPrincipal('member:1');
        $account->during($client, static fn() => $client->request('GET', '/'));
        self::assertResponseStatusCodeSame(200);
        $page = $client->getCrawler()->filter('main');
        self::assertSame(['alpha.card'], self::widgetsIn('cards', $page), 'Another account does not see the default set.');
        self::assertSame(['alpha.box'], self::widgetsIn('boxes', $page), 'Another account does not see the default set.');
    }

    #[Test]
    public function UI_09_AllRemoved(): void
    {
        self::install(on: ['alpha']);
        $client = self::createClient();
        AdminFixture::logIn($client);

        self::post($client, 'alpha.card/remove');
        self::post($client, 'alpha.box/remove');

        $page = $client->request('GET', '/')->filter('main .page-body');
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Du hast alle Widgets entfernt', $page->text());
        self::assertCount(0, $page->filter('[data-widget]'));
        $link = $page->selectLink('Anpassen');
        self::assertGreaterThan(0, $link->count(), 'The empty state does not link to "Anpassen".');
        self::assertStringEndsWith('/?edit=1', $link->link()->getUri());
    }

    /** @return list<string> the keys of the widgets in the row, in order */
    private static function widgetsIn(string $row, Crawler $page): array
    {
        return array_values($page->filter(sprintf('[data-dashboard="%s"] [data-widget]', $row))->extract(['data-widget']));
    }

    /**
     * Submits the form of the editing view that posts to /dashboard/widgets/<path> and follows its redirect back to it.
     *
     * @param array<string, string> $values
     */
    private static function post(KernelBrowser $client, string $path, array $values = []): void
    {
        $editing = $client->request('GET', '/?edit=1');
        self::assertResponseStatusCodeSame(200);
        $form = $editing->filter(sprintf('form[action$="/dashboard/widgets/%s"]', $path));
        self::assertCount(1, $form, sprintf('The editing view has no form for "%s".', $path));
        $client->submit($form->form(), $values);
        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/?edit=1');
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
    }
}
