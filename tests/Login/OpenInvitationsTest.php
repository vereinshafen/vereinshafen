<?php

namespace Vereinshafen\Core\Tests\Login;

use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Members\Member\Member;

final class OpenInvitationsTest extends LoginTestCase
{
    use ClockSensitiveTrait;

    private const string KEY = 'login.open_invitations';
    private const string ID = '#dashboard-open-invitations';
    private const string BOX = '[data-dashboard="boxes"] #dashboard-open-invitations';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const int DAY = 86400;

    #[Test]
    public function IAM_15_OpenInvitations(): void
    {
        self::saveMailSettings();
        self::mockTime();
        $expired = $this->storeLoginMember('Ebba', 'Abgelaufen', 'ebba@example.org', password: null);
        $used = $this->storeLoginMember('Ulf', 'Benutzt', 'ulf@example.org', password: null);
        $reset = $this->storeLoginMember('Rieke', 'Zurueck', 'rieke@example.org', password: null);
        $holder = $this->storeLoginMember('Hinnerk', 'Halter', 'hinnerk@example.org');
        $soonest = $this->storeLoginMember('Ole', 'Frueh', 'ole@example.org', password: null);
        $latest = $this->storeLoginMember('Lene', 'Spaet', 'lene@example.org', password: null);

        $this->addWidget();
        $box = $this->box();
        self::assertStringContainsString('Keine offenen Einladungen', $box->text());

        $this->invite($expired);
        self::advance(2 * self::DAY);
        $this->invite($soonest);
        $soonestExpiry = self::expiryDay();
        self::advance(self::DAY);
        $usedLink = $this->invite($used);
        $this->invite($reset);
        $this->invite($holder);
        $holderExpiry = self::expiryDay();
        self::advance(self::DAY);
        $this->invite($latest);
        $latestExpiry = self::expiryDay();

        $this->setPasswordWith($usedLink, self::NEW_PASSWORD);
        self::assertResponseRedirects('/login');
        $this->requestReset('rieke@example.org');
        $this->setPasswordWith(self::mailedLink('rieke@example.org', '/login/reset/'), self::NEW_PASSWORD);
        self::assertResponseRedirects('/login');
        // The first invitation ran out an hour ago.
        self::advance(3 * self::DAY + 3600);

        $this->logInAdmin();
        $box = $this->box();
        self::assertSame(
            array_map(static fn(Member $member): string => '/members/' . $member->getId(), [$soonest, $holder, $latest]),
            self::memberLinks($box),
            'The box does not list exactly the open invitations, soonest expiry first.',
        );
        foreach ([['Ole', $soonestExpiry], ['Hinnerk', $holderExpiry], ['Lene', $latestExpiry]] as [$name, $expiry]) {
            self::assertStringContainsString($name, $box->text());
            self::assertStringContainsString($expiry, $box->text(), sprintf('The box does not show the day the link of %s expires.', $name));
        }
        foreach (['Ebba', 'Ulf', 'Rieke'] as $missing) {
            self::assertStringNotContainsString($missing, $box->text());
        }
        self::assertStringNotContainsString('Keine offenen Einladungen', $box->text());
    }

    #[Test]
    public function IAM_15_OnlyAddedAndWithRight(): void
    {
        self::saveMailSettings();
        $this->invite($this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org', password: null));

        self::assertCount(0, $this->client->request('GET', '/')->filter(self::ID), 'The widget is shown before it is added.');
        $offered = $this->client->request('GET', '/?edit=1')->filter(sprintf('select[name="widget"] option[value="%s"]', self::KEY));
        self::assertCount(1, $offered, 'The widget is not offered to whoever may grant a role.');
        self::assertSame('Offene Einladungen', trim($offered->text()));
        $this->addWidget();
        self::assertCount(1, $this->client->request('GET', '/')->filter(self::ID), 'The added widget is not shown.');

        // A member who may read the member list but may grant no role.
        $container = self::getContainer();
        $actor = $this->storeLoginMember('Jan', 'Brandt', 'jan@example.org');
        AccessFixture::grant($container, AccessFixture::role($container, 'Leser', ['members.read']), self::key($actor), null);
        $this->logIn('jan@example.org');
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The actor cannot log in.');
        $editing = $this->client->request('GET', '/?edit=1');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $editing->filter(sprintf('select[name="widget"] option[value="%s"]', self::KEY)), 'The widget is offered to an account that may grant no role.');
        self::assertCount(0, $editing->filter(self::ID), 'The widget is shown to an account that may grant no role.');
        self::assertCount(0, $this->client->request('GET', '/')->filter(self::ID), 'The widget is shown to an account that may grant no role.');
    }

    #[Test]
    public function IAM_15_BoxNeedsRightToSeeMembers(): void
    {
        self::saveMailSettings();
        $this->invite($this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org', password: null));

        // A member who may grant every role but may not see members.
        $container = self::getContainer();
        $actor = $this->storeLoginMember('Jan', 'Brandt', 'jan@example.org');
        $granter = self::service(RoleService::class)->create('Rollenvergabe', ['core.roles.grant'], true);
        AccessFixture::grant($container, $granter, self::key($actor), null);
        $this->logIn('jan@example.org');
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The actor cannot log in.');

        // Added where the dashboard still offers it, the box must show nothing.
        $editing = $this->client->request('GET', '/?edit=1');
        self::assertResponseStatusCodeSame(200);
        if ($editing->filter(sprintf('select[name="widget"] option[value="%s"]', self::KEY))->count() > 0) {
            $this->client->submit($editing->filter('form[action$="/dashboard/widgets/add"]')->form(), ['widget' => self::KEY]);
            self::assertResponseRedirects('/?edit=1');
        }

        $dashboard = $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        $box = $dashboard->filter(self::ID);
        $shown = $box->count() > 0 ? trim($box->text()) : '';
        self::assertStringNotContainsString('Svea', $shown, 'The box names an invited member to an account that may not see members.');
        self::assertSame([], $box->count() > 0 ? self::memberLinks($box) : [], 'The box leads to members for an account that may not see members.');
    }

    /** Adds the widget in the editing view of the dashboard as the logged-in administrator. */
    private function addWidget(): void
    {
        $editing = $this->client->request('GET', '/?edit=1');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $editing->filter(sprintf('select[name="widget"] option[value="%s"]', self::KEY)), 'The widget is not offered.');
        $this->client->submit($editing->filter('form[action$="/dashboard/widgets/add"]')->form(), ['widget' => self::KEY]);
        self::assertResponseRedirects('/?edit=1');
    }

    private function box(): Crawler
    {
        $box = $this->client->request('GET', '/')->filter(self::BOX);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $box, 'The added box of the open invitations is not shown once.');

        return $box;
    }

    /**
     * Sends the invitation on the member's page as the administrator, who stays logged in.
     *
     * @return string the path of the mailed link
     */
    private function invite(Member $member): string
    {
        $this->logInAdmin();
        $path = sprintf('/members/%d', $member->getId());
        $buttons = $this->client->request('GET', $path)->selectButton('Einladung senden');
        self::assertCount(1, $buttons, 'The member page offers no invitation.');
        $this->client->submit($buttons->form());
        self::assertResponseRedirects($path);
        LoginForm::followRedirects($this->client);

        return self::mailedLink((string) $member->getEmail(), '/login/invitation/');
    }

    /** The day, as the pages show it, on which a link sent now expires. */
    private static function expiryDay(): string
    {
        return Clock::get()->now()->modify('+7 days')->setTimezone(new DateTimeZone('Europe/Berlin'))->format('d.m.Y');
    }

    /** @return list<string> the paths of the links to members, in their order */
    private static function memberLinks(Crawler $box): array
    {
        $paths = array_map(static fn(string $href): string => (string) parse_url($href, PHP_URL_PATH), $box->filter('a')->extract(['href']));

        return array_values(array_filter($paths, static fn(string $path): bool => preg_match('#^/members/\d+$#', $path) === 1));
    }
}
