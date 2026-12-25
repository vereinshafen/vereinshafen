<?php

namespace Vereinshafen\Core\Tests\Login;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberInput;

final class InvitationTest extends LoginTestCase
{
    use ClockSensitiveTrait;

    private const string EMAIL = 'svea@example.org';
    private const string BUTTON = 'Einladung senden';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const int DAY = 86400;

    #[Test]
    public function IAM_04_LinkSetsPassword(): void
    {
        self::saveMailSettings();
        self::mockTime();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, password: null);

        $link = $this->invite($member);

        // The rule of the administrator: at least 12 characters.
        $page = $this->setPasswordWith($link, 'elf-Zeichen');
        self::assertFalse($this->client->getResponse()->isRedirection(), 'A password under 12 characters was accepted.');
        self::assertGreaterThan(0, $page->filter('input[type="password"].is-invalid')->count(), 'The refusal is not shown at the field.');

        $this->setPasswordWith($link, self::NEW_PASSWORD);
        self::assertResponseRedirects('/login');
        $page = LoginForm::followRedirects($this->client);
        self::assertGreaterThan(0, $page->filter('.alert-success')->count(), 'The login page shows no success message.');

        $this->logIn(self::EMAIL, self::NEW_PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in with the password set from the invitation.');

        $this->client->restart();
        self::assertSame(0, self::passwordFields($this->client->request('GET', $link))->count(), 'The link works a second time.');

        // A new invitation is refused after 7 days.
        $this->logInAdmin();
        $link = $this->invite($member);
        self::advance(7 * self::DAY - 60);
        $this->client->restart();
        self::assertSame(2, self::passwordFields($this->client->request('GET', $link))->count(), 'The link is refused within 7 days.');
        self::advance(120);
        $this->client->restart();
        self::assertSame(0, self::passwordFields($this->client->request('GET', $link))->count(), 'The link still works after 7 days.');
    }

    /** @return iterable<string, array{string}> */
    public static function refusals(): iterable
    {
        yield 'member without the login right' => ['no right'];
        yield 'member who left' => ['left'];
        yield 'member without an e-mail address' => ['no address'];
        yield 'actor who may grant nothing' => ['actor'];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function IAM_04_OfferedOnlyWhenPossible(string $case): void
    {
        self::saveMailSettings();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, password: null);
        $path = sprintf('/members/%d', $member->getId());

        // Offered while everything fits; the form is kept for the direct POST.
        $buttons = $this->client->request('GET', $path)->selectButton(self::BUTTON);
        self::assertCount(1, $buttons, 'The administrator is not offered the invitation of a member who may log in.');
        $form = $buttons->form();

        if ($case === 'no right') {
            $this->revokeLoginRole($member);
        } elseif ($case === 'left') {
            self::changeMember($member, static function (MemberInput $input): void {
                $input->periods = [self::period('2019-03-01', '-1 day')];
            });
        } elseif ($case === 'no address') {
            self::changeMember($member, static function (MemberInput $input): void {
                $input->email = null;
            });
        } else {
            $adminSession = $this->sessionId();
            $this->logInActorWhoMayGrantNothing();
            // The kept form carries a token of the administrator's session; the actor's session gets the same tokens, so only the missing right can refuse the POST.
            $this->copyCsrfTokens($adminSession, $this->sessionId());
        }

        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $this->client->getCrawler()->selectButton(self::BUTTON), 'The invitation is offered.');

        // Removing the address queues the notice to the old one (MEM-17); only the POST must queue nothing.
        $queued = self::mailIds();
        $this->client->submit($form);
        $status = $this->client->getResponse()->getStatusCode();
        $page = LoginForm::followRedirects($this->client);
        self::assertTrue($status >= 400 || $page->filter('.alert-success')->count() === 0, 'The direct POST reports success.');
        self::assertSame($queued, self::mailIds(), 'The direct POST queued a mail.');
    }

    #[Test]
    public function IAM_04_NeedsRightToSeeMembers(): void
    {
        self::saveMailSettings();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, password: null);
        $path = sprintf('/members/%d', $member->getId());

        // The form of the administrator, kept for the direct POST.
        $buttons = $this->client->request('GET', $path)->selectButton(self::BUTTON);
        self::assertCount(1, $buttons, 'The administrator is not offered the invitation of a member who may log in.');
        $form = $buttons->form();

        // A member who may grant every role but may not see members.
        $adminSession = $this->sessionId();
        $container = self::getContainer();
        $actor = $this->storeLoginMember('Jan', 'Brandt', 'jan@example.org');
        $granter = self::service(RoleService::class)->create('Rollenvergabe', ['core.roles.grant'], true);
        AccessFixture::grant($container, $granter, self::key($actor), null);
        $this->logIn('jan@example.org');
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The actor cannot log in.');
        // Only the missing right may refuse the POST, not the token of another session.
        $this->copyCsrfTokens($adminSession, $this->sessionId());

        $queued = self::mailIds();
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($queued, self::mailIds(), 'The POST without the right to see members queued a mail.');
    }

    /** @return iterable<string, array{string}> */
    public static function openLinks(): iterable
    {
        yield 'invitation' => ['invitation'];
        yield 'reset' => ['reset'];
    }

    #[Test]
    #[DataProvider('openLinks')]
    public function SEC_02_AddressChangeEndsOpenLinks(string $case): void
    {
        self::saveMailSettings();
        if ($case === 'invitation') {
            $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, password: null);
            $link = $this->invite($member);
        } else {
            $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
            $this->requestReset(self::EMAIL);
            $link = self::mailedLink(self::EMAIL, '/login/reset/');
        }

        // The form of the link, opened while the address was still the old one.
        $this->client->restart();
        $fields = self::passwordFields($this->client->request('GET', $link));
        self::assertCount(2, $fields, 'The link does not ask for the new password before the address changes.');
        $formNode = $fields->first()->closest('form');
        self::assertNotNull($formNode, 'The password fields stand in no form.');
        $form = $formNode->form();
        $values = [];
        foreach ($fields->extract(['name']) as $name) {
            $values[$name] = self::NEW_PASSWORD;
        }

        $newAddress = 'svea.neu@example.org';
        self::changeMember($member, static function (MemberInput $input) use ($newAddress): void {
            $input->email = $newAddress;
        });

        $this->client->submit($form, $values);
        self::assertResponseStatusCodeSame(410);
        $this->client->restart();
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(410);

        $this->logIn($newAddress, self::NEW_PASSWORD);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The link set the password after the address changed.');
    }

    /** A member who may read the member list but may grant no role logs in. */
    private function logInActorWhoMayGrantNothing(): void
    {
        $container = self::getContainer();
        $actor = $this->storeLoginMember('Jan', 'Brandt', 'jan@example.org');
        AccessFixture::grant($container, AccessFixture::role($container, 'Leser', ['members.read']), self::key($actor), null);
        $this->logIn('jan@example.org');
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The actor cannot log in.');
    }

    /** The id of the client's session. */
    private function sessionId(): string
    {
        $cookie = $this->client->getCookieJar()->get(self::sessionFactory()->createSession()->getName());
        self::assertNotNull($cookie, 'The client has no session.');

        return $cookie->getValue();
    }

    /** Copies the CSRF tokens stored in one session into another. */
    private static function copyCsrfTokens(string $fromId, string $toId): void
    {
        $from = self::sessionFactory()->createSession();
        $from->setId($fromId);
        $from->start();
        $to = self::sessionFactory()->createSession();
        $to->setId($toId);
        $to->start();
        // A token checked without the session (stateless) has nothing to copy.
        foreach ($from->all() as $name => $value) {
            if (str_starts_with($name, '_csrf/')) {
                $to->set($name, $value);
            }
        }
        $to->save();
    }

    private static function sessionFactory(): SessionFactoryInterface
    {
        $factory = self::getContainer()->get('session.factory');
        self::assertInstanceOf(SessionFactoryInterface::class, $factory);

        return $factory;
    }

    /** Sends the invitation on the member's page as the logged-in administrator; returns the path of the mailed link. */
    private function invite(Member $member): string
    {
        $path = sprintf('/members/%d', $member->getId());
        $buttons = $this->client->request('GET', $path)->selectButton(self::BUTTON);
        self::assertCount(1, $buttons, 'The member page offers no invitation.');
        $before = count(self::mailIds());
        $this->client->submit($buttons->form());
        self::assertResponseRedirects($path);
        LoginForm::followRedirects($this->client);
        self::assertCount($before + 1, self::mailIds(), 'The invitation queued no mail.');

        return self::mailedLink(self::EMAIL, '/login/invitation/');
    }
}
