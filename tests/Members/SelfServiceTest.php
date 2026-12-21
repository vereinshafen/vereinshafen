<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\SelfServiceTestCase;
use Vereinshafen\Members\Rank\FeeInterval;
use Vereinshafen\Members\Rank\FeeKind;

final class SelfServiceTest extends SelfServiceTestCase
{
    private const string ENTRY = 'Meine Daten';

    #[Test]
    public function SELF_01_SwitchNeedsModulesRight(): void
    {
        $container = self::getContainer();
        $this->logInAdmin();
        [$box] = self::settingsSwitch($this->client->request('GET', '/system/settings'), self::SELF_SERVICE_LABEL);
        self::assertFalse($box->hasValue(), 'The switch "' . self::SELF_SERVICE_LABEL . '" is on by default.');

        $this->switchMemberLogin(true);
        $technician = $this->storeLoginMember('Svea', 'Ankerberg', 'svea@example.org');
        AccessFixture::grant($container, AccessFixture::role($container, 'Technik', ['core.modules.manage']), self::key($technician), null);
        $this->storeLoginMember('Jan', 'Brandt', 'jan@example.org');

        // Without the right the card is not offered.
        $this->logIn('jan@example.org');
        self::assertTrue(LoginForm::isLoggedIn($this->client));
        $page = $this->client->request('GET', '/system/settings');
        if ($this->client->getResponse()->getStatusCode() === 200) {
            self::assertCount(0, self::settingsLabels($page, self::SELF_SERVICE_LABEL), 'A member without the right sees the switch.');
        } else {
            self::assertResponseStatusCodeSame(403);
        }

        // With it the member switches it on.
        $this->logIn('svea@example.org');
        self::assertTrue(LoginForm::isLoggedIn($this->client));
        $this->switchSetting(self::SELF_SERVICE_LABEL, true);

        $this->logInAdmin();
        [$box] = self::settingsSwitch($this->client->request('GET', '/system/settings'), self::SELF_SERVICE_LABEL);
        self::assertTrue($box->hasValue(), 'The member with the right did not switch "' . self::SELF_SERVICE_LABEL . '" on.');
    }

    /** @return iterable<string, array{bool, bool, bool}> switch on, logged in as the member (else the administrator), the page and its entries are there */
    public static function switchCases(): iterable
    {
        yield 'switch off: member' => [false, true, false];
        yield 'switch on: member' => [true, true, true];
        yield 'switch on: administrator' => [true, false, false];
    }

    #[Test]
    #[DataProvider('switchCases')]
    public function SELF_01_SwitchGovernsPage(bool $on, bool $asMember, bool $offered): void
    {
        $this->storeOwner(selfService: $on);
        if ($asMember) {
            $this->logInOwner();
        } else {
            $this->logInAdmin();
        }

        $dashboard = $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        $entries = [
            'side menu' => $dashboard->filter('#sidebar-menu .nav-link-title'),
            'account menu' => $dashboard->filter('.dropdown-menu .dropdown-item'),
            'dashboard' => $dashboard->filter('main#content .page-body a, main#content .page-body .card-title'),
        ];
        foreach ($entries as $where => $nodes) {
            $found = $nodes->reduce(static fn(Crawler $node): bool => str_contains($node->text(), self::ENTRY))->count() > 0;
            self::assertSame($offered, $found, sprintf('"%s" in the %s: expected %s.', self::ENTRY, $where, $offered ? 'yes' : 'no'));
        }

        $this->client->request('GET', self::PAGE);
        if ($offered) {
            self::assertResponseStatusCodeSame(200);
        } else {
            self::assertResponseStatusCodeSame(404);
        }
    }

    #[Test]
    public function SELF_01_PageShowsOwnData(): void
    {
        $status = self::storeStatus('Aktiv');
        $rank = self::storeRank('Steuermann', FeeKind::Reduced, FeeInterval::Monthly, 1250);
        $job = (int) self::storeOwnField('beruf', 'Beruf', true)->getId();
        $note = (int) self::storeOwnField('bemerkung', 'Bemerkung des Vorstands', false, 2)->getId();
        $this->storeOwner($status, $rank, [$job => 'Segelmacher', $note => 'Schuldet noch Arbeitsstunden']);

        $this->logInOwner();
        $page = $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(200);

        $main = $page->filter('main')->text();
        foreach (['Svea', 'Ankerberg', 'Aktiv', 'Steuermann', 'Ermäßigt', 'Monatlich', '12,50', '01.03.2019'] as $shown) {
            self::assertStringContainsString($shown, $main, sprintf('The page does not show "%s".', $shown));
        }
        foreach (['Bemerkung des Vorstands', 'Schuldet noch Arbeitsstunden'] as $hidden) {
            self::assertStringNotContainsString($hidden, $page->filter('body')->text(), 'The page shows the field without the mark.');
        }

        $values = self::ownForm($page)->getValues();
        $editable = [
            'nickname' => 'Ankerchen',
            'street' => self::OWNER_STREET,
            'postal_code' => '1010',
            'city' => 'Wien',
            'country' => 'AT',
            'email' => self::OWNER_EMAIL,
            "custom[f$job]" => 'Segelmacher',
        ];
        foreach ($editable as $name => $value) {
            self::assertSame($value, $values[$name] ?? null, sprintf('The form does not offer "%s" with its value.', $name));
        }
        foreach (array_keys($values) as $name) {
            foreach (['first_name', 'last_name', 'status', 'rank', 'periods', "custom[f$note]"] as $readOnly) {
                self::assertStringNotContainsString($readOnly, $name, sprintf('The form lets the member change "%s".', $readOnly));
            }
        }
    }

    #[Test]
    public function SELF_01_MemberChangesOwnData(): void
    {
        $status = self::storeStatus('Aktiv');
        $otherStatus = self::storeStatus('Passiv', 2);
        $rank = self::storeRank('Steuermann');
        $otherRank = self::storeRank('Kapitän');
        $job = (int) self::storeOwnField('beruf', 'Beruf', true)->getId();
        $note = (int) self::storeOwnField('bemerkung', 'Bemerkung des Vorstands', false, 2)->getId();
        $member = $this->storeOwner($status, $rank, [$job => 'Segelmacher', $note => 'Schuldet noch Arbeitsstunden']);
        $id = (int) $member->getId();

        $this->logInOwner();
        $this->saveOwnData([
            'nickname' => 'Svenni',
            'street' => 'Hafenweg 3',
            'postal_code' => '1020',
            "custom[f$job]" => 'Bootsbauerin',
        ]);
        self::assertResponseRedirects(self::PAGE);

        $saved = self::owner($member);
        self::assertSame(['Svenni', 'Hafenweg 3', '1020', 'Wien'], [$saved->getNickname(), $saved->getStreet(), $saved->getPostalCode(), $saved->getCity()]);
        self::assertSame('Bootsbauerin', self::storedValues()[$id][$job] ?? null);

        // Values the form does not offer, posted anyway.
        $form = self::ownForm($this->client->request('GET', self::PAGE));
        $posted = $form->getPhpValues();
        $posted['first_name'] = 'Sabine';
        $posted['last_name'] = 'Brandt';
        $posted['status'] = (string) $otherStatus->getId();
        $posted['rank'] = (string) $otherRank->getId();
        $posted['periods'] = [['joined_on' => '01.01.2000', 'left_on' => '31.12.2001']];
        $posted['custom'] = (is_array($posted['custom'] ?? null) ? $posted['custom'] : []) + ["f$note" => 'Alles beglichen'];
        $this->client->request('POST', self::PAGE, $posted);
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());

        $after = self::owner($member);
        self::assertSame(['Svea', 'Ankerberg'], [$after->getFirstName(), $after->getLastName()]);
        self::assertSame([$status->getId(), $rank->getId()], [$after->getStatus()?->getId(), $after->getRank()?->getId()]);
        self::assertSame('2019-03-01', $after->getJoinedOn()?->format('Y-m-d'));
        self::assertNull($after->getLeftOn());
        self::assertCount(1, $after->getPeriods());
        self::assertSame('Schuldet noch Arbeitsstunden', self::storedValues()[$id][$note] ?? null);

        $authors = self::connection()->fetchFirstColumn('SELECT principal_key FROM members__change WHERE member_id = ? ORDER BY id', [$id]);
        self::assertNotSame([], $authors, 'The save is not logged.');
        self::assertSame(array_fill(0, count($authors), self::key($member)), $authors, 'The log does not name the member as author.');
    }
}
