<?php

namespace Vereinshafen\Core\Tests\Access;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;

/** The system pages; the members module runs, so the settings page has a card. */
final class SystemPagesTest extends MembersTestCase
{
    /**
     * @return iterable<string, array{list<string>, string|null, bool}>
     */
    public static function pages(): iterable
    {
        // the pages, the right they take (null: the administrator alone), whether they have a menu entry
        yield 'areas and roles' => [['/system/areas', '/system/roles'], 'core.roles.manage', true];
        yield 'modules' => [['/system/modules'], 'core.modules.manage', true];
        yield 'settings' => [['/system/settings'], 'core.modules.manage', true];
        yield 'mail list' => [['/system/mail'], 'core.mail.manage', true];
        yield 'mail settings' => [['/system/mail/settings'], 'core.mail.manage', false];
        yield 'mail templates' => [['/system/mail/templates'], 'core.mail.manage', false];
        yield 'failed mails' => [['/system/mail/failed'], 'core.mail.manage', false];
        yield 'password of the administrator' => [['/system/password'], null, false];
    }

    /** @param list<string> $paths */
    #[Test]
    #[DataProvider('pages')]
    public function ROLE_08_PagesFollowTheirRights(array $paths, ?string $right, bool $inMenu): void
    {
        $client = $this->client;
        $admin = self::stored(Admin::class, ['email' => AdminFixture::EMAIL]);
        $container = $client->getContainer();
        // Stored settings make the mail settings page render its test mail form too.
        $mailStore = $container->get(MailSettingsStore::class);
        self::assertInstanceOf(MailSettingsStore::class, $mailStore);
        $mailStore->save(new MailSettings('smtp.example.org', 587, MailEncryption::StartTls, '', '', 'verein@example.org', 'Verein'), false);

        // With a right the page needs no other; for the administrator's own page the holder has every right.
        $registry = $container->get(RightRegistry::class);
        self::assertInstanceOf(RightRegistry::class, $registry);
        $holderRights = $right === null ? array_map(static fn($registered): string => $registered->key, $registry->all()) : [$right];
        $holder = new TestPrincipal('member:1');
        AccessFixture::grant($container, AccessFixture::role($container, 'Halter', $holderRights), $holder->key(), null);
        $without = new TestPrincipal('member:2');

        foreach ($paths as $path) {
            $client->loginUser($admin, AdminFixture::FIREWALL);
            $client->request('GET', $path);
            self::assertResponseStatusCodeSame(200, $path . ' for the administrator');
            if ($inMenu) {
                self::assertTrue(self::menuLinks($client, $admin, null, $path), $path . ': the administrator has no menu entry.');
            }

            self::open($client, $admin, $holder, $path);
            self::assertResponseStatusCodeSame($right === null ? 403 : 200, $path . ($right === null ? ' for a holder of every right' : ' with ' . $right));
            if ($inMenu) {
                self::assertTrue(self::menuLinks($client, $admin, $holder, $path), $path . ': the holder of the right has no menu entry.');
            }

            if ($right !== null) {
                self::open($client, $admin, $without, $path);
                self::assertResponseStatusCodeSame(403, $path . ' without ' . $right);
                if ($inMenu) {
                    self::assertFalse(self::menuLinks($client, $admin, $without, $path), $path . ': the menu entry shows without the right.');
                }
            }
        }
    }

    private static function open(KernelBrowser $client, Admin $admin, TestPrincipal $principal, string $path): void
    {
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $principal->during($client, static fn(): Crawler => $client->request('GET', $path));
    }

    /** Whether the side menu of the dashboard links to the path, for the principal or, with null, the administrator. */
    private static function menuLinks(KernelBrowser $client, Admin $admin, ?TestPrincipal $principal, string $path): bool
    {
        $page = null;
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $request = static function () use ($client, &$page): void {
            $page = $client->request('GET', '/');
        };
        $principal === null ? $request() : $principal->during($client, $request);
        self::assertResponseStatusCodeSame(200, 'The dashboard does not open.');
        self::assertInstanceOf(Crawler::class, $page);

        return $page->filter(sprintf('#sidebar-menu a[href="%s"]', $path))->count() > 0;
    }
}
