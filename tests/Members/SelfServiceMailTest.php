<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\SelfServiceTestCase;
use Vereinshafen\Members\Member\MemberInput;

final class SelfServiceMailTest extends SelfServiceTestCase
{
    use ClockSensitiveTrait;

    private const string NEW_EMAIL = 'ankerberg@example.net';
    private const string OTHER_EMAIL = 'jan@example.org';
    private const int DAY = 86400;

    #[Test]
    public function SELF_02_NewAddressHoldsAfterConfirmation(): void
    {
        self::saveMailSettings();
        $member = $this->storeOwner();
        $this->logInOwner();

        $this->saveOwnData(['email' => self::NEW_EMAIL]);
        self::assertResponseRedirects(self::PAGE);
        self::assertSame(self::OWNER_EMAIL, self::owner($member)->getEmail(), 'The new address holds before its confirmation.');
        self::assertSame([], self::mailsTo(self::OWNER_EMAIL), 'The old address got a mail before the confirmation.');
        $link = self::mailedLink(self::NEW_EMAIL, self::LINK_PREFIX);

        $this->confirmWith($link);
        self::assertSame(self::NEW_EMAIL, self::owner($member)->getEmail(), 'The confirmed address does not hold.');
        $notices = self::mailsTo(self::OWNER_EMAIL);
        self::assertCount(1, $notices, 'The old address got no notice.');
        self::assertStringNotContainsStringIgnoringCase(self::NEW_EMAIL, $notices[0], 'The notice names the new address.');
    }

    /** @return iterable<string, array{string}> */
    public static function linkCases(): iterable
    {
        yield 'just before the end' => ['before'];
        yield 'after the end' => ['after'];
        yield 'used once' => ['used'];
    }

    #[Test]
    #[DataProvider('linkCases')]
    public function SELF_02_LinkValid24Hours(string $case): void
    {
        self::saveMailSettings();
        self::mockTime();
        $member = $this->storeOwner();
        $this->logInOwner();
        $this->saveOwnData(['email' => self::NEW_EMAIL]);
        $link = self::mailedLink(self::NEW_EMAIL, self::LINK_PREFIX);

        if ($case === 'before') {
            self::advance(self::DAY - 60);
            $this->confirmWith($link);
            self::assertSame(self::NEW_EMAIL, self::owner($member)->getEmail(), 'The link is refused within 24 hours.');

            return;
        }
        if ($case === 'after') {
            self::advance(self::DAY + 60);
        } else {
            $this->confirmWith($link);
            self::assertSame(self::NEW_EMAIL, self::owner($member)->getEmail(), 'The link does not confirm the first time.');
            // Back to the old address, so a second confirmation would show.
            self::changeMember($member, static function (MemberInput $input): void {
                $input->email = self::OWNER_EMAIL;
            });
        }
        $this->confirmWith($link);
        self::assertSame(self::OWNER_EMAIL, self::owner($member)->getEmail(), 'The link was accepted.');
    }

    /** @return iterable<string, array{string, string}> when the address is taken, the address the member enters */
    public static function takenCases(): iterable
    {
        yield 'at entry' => ['entry', self::OTHER_EMAIL];
        yield 'at entry in other case' => ['entry', 'Jan@Example.ORG'];
        yield 'at confirmation' => ['confirmation', self::OTHER_EMAIL];
    }

    #[Test]
    #[DataProvider('takenCases')]
    public function SELF_02_TakenAddressRefused(string $when, string $entered): void
    {
        self::saveMailSettings();
        $member = $this->storeOwner();
        $otherInput = self::input('Jan', 'Brandt');
        $otherInput->email = $when === 'entry' ? self::OTHER_EMAIL : null;
        $other = self::storeMember($otherInput);
        $this->logInOwner();
        $mails = self::mailIds();

        $page = $this->saveOwnData(['email' => $entered]);
        if ($when === 'entry') {
            self::assertRefusedAt('email', $page);
            self::assertSame($mails, self::mailIds(), 'A mail was queued for a taken address.');
        } else {
            $link = self::mailedLink(self::OTHER_EMAIL, self::LINK_PREFIX);
            // Meanwhile the other member gets the address.
            self::changeMember($other, static function (MemberInput $input): void {
                $input->email = self::OTHER_EMAIL;
            });
            $this->confirmWith($link);
            self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
        }

        self::assertSame(self::OWNER_EMAIL, self::owner($member)->getEmail(), 'The member got the taken address.');
        self::assertSame(self::OTHER_EMAIL, self::owner($other)->getEmail(), 'The other member lost the address.');
    }

    /** @return iterable<string, array{string}> */
    public static function changeCases(): iterable
    {
        yield 'address and a marked field' => ['fields'];
        yield 'a confirmed new address' => ['email'];
        yield 'a save without a difference' => ['nothing'];
        yield 'a change by the administrator' => ['administrator'];
    }

    #[Test]
    #[DataProvider('changeCases')]
    public function SELF_03_AdministratorIsMailed(string $case): void
    {
        self::saveMailSettings();
        $job = (int) self::storeOwnField('beruf', 'Beruf', true)->getId();
        $member = $this->storeOwner(values: [$job => 'Segelmacher']);
        $values = [self::OWNER_STREET, 'Hafenweg 3', 'Segelmacher', 'Bootsbauerin', self::OWNER_EMAIL, self::NEW_EMAIL];

        if ($case === 'administrator') {
            $this->save(sprintf('/members/%d/edit', $member->getId()), ['street' => 'Hafenweg 3']);
            self::assertResponseRedirects(sprintf('/members/%d', $member->getId()));
            self::assertSame('Hafenweg 3', self::owner($member)->getStreet());
            self::assertSame([], self::mailsTo(AdminFixture::EMAIL), 'A change by the administrator was mailed.');

            return;
        }

        $this->logInOwner();
        if ($case === 'nothing') {
            $this->saveOwnData([]);
            self::assertSame([], self::mailsTo(AdminFixture::EMAIL), 'A save without a difference was mailed.');

            return;
        }
        if ($case === 'fields') {
            $this->saveOwnData(['street' => 'Hafenweg 3', "custom[f$job]" => 'Bootsbauerin']);
            $changed = ['Straße', 'Beruf'];
            $unchanged = ['Spitzname', 'Postleitzahl'];
        } else {
            $this->saveOwnData(['email' => self::NEW_EMAIL]);
            self::assertSame([], self::mailsTo(AdminFixture::EMAIL), 'The administrator was mailed before the confirmation.');
            $this->confirmWith(self::mailedLink(self::NEW_EMAIL, self::LINK_PREFIX));
            self::assertSame(self::NEW_EMAIL, self::owner($member)->getEmail());
            $changed = ['E-Mail'];
            $unchanged = ['Straße', 'Beruf'];
        }

        $mails = self::mailsTo(AdminFixture::EMAIL);
        self::assertCount(1, $mails, 'The administrator did not get exactly one mail.');
        self::assertStringContainsString('Svea Ankerberg', $mails[0], 'The mail does not name the member.');
        foreach ($changed as $label) {
            self::assertStringContainsString($label, $mails[0], sprintf('The mail does not name the field "%s".', $label));
        }
        foreach ($unchanged as $label) {
            self::assertStringNotContainsString($label, $mails[0], sprintf('The mail names the unchanged field "%s".', $label));
        }
        foreach ($values as $value) {
            self::assertStringNotContainsStringIgnoringCase($value, $mails[0], 'The mail holds a value.');
        }
    }
}
