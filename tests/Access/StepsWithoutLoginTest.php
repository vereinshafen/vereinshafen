<?php

namespace Vereinshafen\Core\Tests\Access;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\ActingProbe;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;
use Vereinshafen\Core\Tests\Support\SelfServiceTestCase;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberChange;

/**
 * Who acts in the steps of the login module and of "Meine Daten" that run
 * without a login (SEC-20, SEC-22), seen by the write probe of the fixture
 * module "acting": it records who acts at every write to the database.
 */
final class StepsWithoutLoginTest extends SelfServiceTestCase
{
    private const string OTHER_EMAIL = 'jan@example.org';
    private const string NEW_EMAIL = 'ankerberg@example.net';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';

    protected static function modules(): array
    {
        return ['members', 'login', 'finance', 'acting'];
    }

    #[Test]
    public function SEC_20_DuringLogin(): void
    {
        $member = $this->storeLoginMember('Anna', 'Berg', self::OTHER_EMAIL);
        $key = self::key($member);
        SecondFactorFixture::totp(self::getContainer(), $key);
        $codes = SecondFactorFixture::recoveryCodes(self::getContainer(), $key);
        $codePage = $this->logIn(self::OTHER_EMAIL);

        ActingProbe::clear(self::dataDir());
        $this->submitRecoveryCode($codePage, $codes[0]);

        self::assertSame(9, SecondFactorFixture::unusedRecoveryCodeCount(self::getContainer(), $key), 'The recovery code was not used.');
        $writers = ActingProbe::writers(self::dataDir(), 'core__recovery_code');
        self::assertNotSame([], $writers, 'No write of the used recovery code was recorded.');
        self::assertSame([$key], array_values(array_unique($writers)), 'The recovery code was not used as the account that passed its password.');
    }

    /** @return iterable<string, array{string}> */
    public static function stepsWithoutLogin(): iterable
    {
        yield 'setup with the first member in a fresh browser' => ['setup'];
        yield 'redeeming an invitation with the administrator logged in' => ['invitation'];
        yield 'asking for a member\'s reset' => ['reset asked'];
        yield 'redeeming a reset with the administrator logged in' => ['reset redeemed'];
        yield 'confirming an e-mail address with another member logged in' => ['confirmation'];
    }

    #[Test]
    #[DataProvider('stepsWithoutLogin')]
    public function SEC_20_StepsWithoutLogin(string $case): void
    {
        self::saveMailSettings();
        switch ($case) {
            case 'setup':
                $this->runSetupWithFirstMember();
                self::stored(Member::class, ['firstName' => 'Svea']);
                break;

            case 'invitation':
                $member = $this->storeLoginMember('Svea', 'Ankerberg', self::OWNER_EMAIL, password: null);
                $this->logInAdmin();
                $buttons = $this->client->request('GET', sprintf('/members/%d', $member->getId()))->selectButton('Einladung senden');
                self::assertCount(1, $buttons, 'The member page offers no invitation.');
                $this->client->submit($buttons->form());
                LoginForm::followRedirects($this->client);
                $link = self::mailedLink(self::OWNER_EMAIL, '/login/invitation/');

                ActingProbe::clear(self::dataDir());
                $this->setPasswordInThisSession($link);
                self::assertPasswordSet($member);
                break;

            case 'reset asked':
                $this->storeLoginMember('Svea', 'Ankerberg', self::OWNER_EMAIL);
                $before = count(self::mailIds());

                ActingProbe::clear(self::dataDir());
                $this->requestReset(self::OWNER_EMAIL);
                self::assertCount($before + 1, self::mailIds(), 'Asking for the reset queued no mail.');
                break;

            case 'reset redeemed':
                $member = $this->storeLoginMember('Svea', 'Ankerberg', self::OWNER_EMAIL);
                $this->requestReset(self::OWNER_EMAIL);
                $link = self::mailedLink(self::OWNER_EMAIL, '/login/reset/');
                $this->logInAdmin();

                ActingProbe::clear(self::dataDir());
                $this->setPasswordInThisSession($link);
                self::assertPasswordSet($member);
                break;

            default:
                $member = $this->confirmWithOtherMemberLoggedIn();
                self::assertSame(self::NEW_EMAIL, self::owner($member)->getEmail(), 'The confirmed address does not hold.');
        }

        $writes = ActingProbe::writes(self::dataDir());
        self::assertNotSame([], $writes, 'The step wrote nothing the probe saw.');
        foreach ($writes as $write) {
            self::assertSame('system', $write['actor'], sprintf('A write of the step to %s was done as %s.', $write['table'], $write['actor']));
        }
    }

    #[Test]
    public function SEC_22_ConfirmedEmailAsMember(): void
    {
        self::saveMailSettings();
        $member = $this->confirmWithOtherMemberLoggedIn();

        self::assertSame(self::NEW_EMAIL, self::owner($member)->getEmail(), 'The confirmed address does not hold.');
        $entries = array_values(array_filter(
            self::changesOf((int) $member->getId()),
            static fn(MemberChange $entry): bool => in_array('email', $entry->getFields(), true)
        ));
        self::assertCount(1, $entries, 'The confirmed change of the address is not logged once.');
        self::assertSame(self::key($member), $entries[0]->getPrincipalKey(), 'The confirmed change is not logged as the member who asked for it.');

        $notices = self::mailsTo(self::OWNER_EMAIL);
        self::assertCount(1, $notices, 'The old address did not get exactly the notice of the confirmation.');
        self::assertStringNotContainsStringIgnoringCase(self::NEW_EMAIL, $notices[0], 'The old address got the mail of a change by someone else.');
    }

    /**
     * The owner asks for a new address; another member logs in in the same browser and the owner's link is opened there.
     * The probe is emptied right before the link is opened.
     */
    private function confirmWithOtherMemberLoggedIn(): Member
    {
        $member = $this->storeOwner();
        $this->logInOwner();
        $this->saveOwnData(['email' => self::NEW_EMAIL]);
        self::assertResponseRedirects(self::PAGE);
        $link = self::mailedLink(self::NEW_EMAIL, self::LINK_PREFIX);
        $this->storeLoginMember('Jan', 'Brandt', self::OTHER_EMAIL);
        $this->logIn(self::OTHER_EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The other member cannot log in.');

        ActingProbe::clear(self::dataDir());
        $page = $this->client->request('GET', $link);
        $forms = $page->filter('main form');
        if ($this->client->getResponse()->getStatusCode() === 200 && $forms->count() > 0) {
            $this->client->submit($forms->first()->form());
        }

        return $member;
    }

    /** Opens the link of an invitation or reset mail in the client's session as it is and submits the new password twice. */
    private function setPasswordInThisSession(string $link): void
    {
        $fields = self::passwordFields($this->client->request('GET', $link));
        self::assertCount(2, $fields, 'The page of the link does not ask for the new password twice.');
        $formNode = $fields->first()->closest('form');
        self::assertNotNull($formNode, 'The password fields stand in no form.');
        $values = [];
        foreach ($fields->extract(['name']) as $name) {
            $values[$name] = self::NEW_PASSWORD;
        }
        $this->client->submit($formNode->form(), $values);
        LoginForm::followRedirects($this->client);
    }

    private static function assertPasswordSet(Member $member): void
    {
        $hash = self::connection()->fetchOne('SELECT password_hash FROM login__account WHERE member_id = ?', [$member->getId()]);
        self::assertIsString($hash, 'The member has no password.');
        self::assertTrue(password_verify(self::NEW_PASSWORD, $hash), 'The new password was not set.');
    }

    /** Runs the setup in a fresh browser, with the first member; the probe is emptied right before its second page is sent. */
    private function runSetupWithFirstMember(): void
    {
        $page = $this->sendFirstPage();

        ActingProbe::clear(self::dataDir());
        $this->client->submit($page->selectButton('Einrichtung abschließen')->form(), [
            'first_member[first_name]' => 'Svea',
            'first_member[last_name]' => 'Ankerberg',
            'first_member[email]' => self::OWNER_EMAIL,
            'first_member[password][first]' => self::MEMBER_PASSWORD,
            'first_member[password][second]' => self::MEMBER_PASSWORD,
        ]);
        self::assertResponseRedirects('/login', 303);
    }

    /** @return list<MemberChange> */
    private static function changesOf(int $memberId): array
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();

        return array_values(array_filter(
            $entityManager->getRepository(MemberChange::class)->findAll(),
            static fn(MemberChange $entry): bool => $entry->getMemberId() === $memberId
        ));
    }
}
