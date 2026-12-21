<?php

namespace Vereinshafen\Core\Tests\Login;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\TestKernel;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberInput;

final class MemberLoginTest extends LoginTestCase
{
    private const string EMAIL = 'svea@example.org';
    private const int MAX_ATTEMPTS = 5;
    // The throttling interval of the test environment (config/packages/security.yaml, when@test).
    private const int INTERVAL_SECONDS = 2;

    protected static function modules(): array
    {
        return ['members', 'login', 'finance'];
    }

    #[Test]
    public function IAM_01_ModuleIsAlwaysPresent(): void
    {
        // A fresh installation has stored no module at all.
        self::writeState(new ModuleState());
        $this->client = self::createClient();
        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->boot();
        self::assertContains('login', array_keys($kernel->modules()->loaded()), 'The login module does not run without a step.');

        $this->logInAdmin();
        $page = $this->client->request('GET', '/system/settings');
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(self::SWITCH_LABEL, $page->text(), 'The switch of the login module is not offered.');
    }

    #[Test]
    public function IAM_01_SwitchDecides(): void
    {
        $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);

        $this->logIn(self::EMAIL);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'A member logged in while the switch is off.');
        $this->logIn(AdminFixture::USERNAME, AdminFixture::PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The administrator cannot log in while the switch is off.');

        $this->switchMemberLogin(true);
        $this->logIn(self::EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in after the switch was turned on.');
    }

    /** @return iterable<string, array{string, bool}> the case and whether the member logs in */
    public static function loginCases(): iterable
    {
        yield 'address as stored' => ['as stored', true];
        yield 'address in another case' => ['other case', true];
        yield 'without a role with "Darf sich anmelden"' => ['no role', false];
        yield 'after leaving' => ['left', false];
        yield 'wrong password' => ['wrong password', false];
        yield 'without a password' => ['no password', false];
    }

    #[Test]
    #[DataProvider('loginCases')]
    public function IAM_03_LogsInWithEmailAndPassword(string $case, bool $logsIn): void
    {
        $this->switchMemberLogin(true);
        $refused = $this->unknownAccountError();
        $member = $this->storeLoginMember(
            'Svea',
            'Ankerberg',
            self::EMAIL,
            password: $case === 'no password' ? null : self::MEMBER_PASSWORD,
            leftOn: $case === 'left' ? '-1 day' : null,
            withRole: $case !== 'no role',
        );
        if ($case === 'no role') {
            AccessFixture::grant(self::getContainer(), AccessFixture::role(self::getContainer(), 'Leser', ['members.read']), self::key($member), null);
        }

        $page = $this->logIn(
            $case === 'other case' ? 'SVEA@Example.ORG' : self::EMAIL,
            $case === 'wrong password' ? 'ein-falsches-Passwort' : self::MEMBER_PASSWORD,
        );

        if ($logsIn) {
            self::assertSame('', self::loginError($page), 'The login was refused.');
            self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member is not logged in.');
        } else {
            self::assertSame($refused, self::loginError($page), 'The refusal does not say the same as for an unknown address.');
            self::assertFalse(LoginForm::isLoggedIn($this->client), 'The member is logged in.');
        }
    }

    #[Test]
    public function IAM_03_WrongPasswordsAreSlowedDown(): void
    {
        $this->switchMemberLogin(true);
        $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);

        // The throttling window runs on a mocked clock that stands still until the test moves it.
        ClockMock::withClockMock(true);
        try {
            for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
                $this->logIn(self::EMAIL, 'ein-falsches-Passwort-' . $attempt);
                self::assertFalse(LoginForm::isLoggedIn($this->client), 'A wrong password logged in.');
            }

            $page = $this->logIn(self::EMAIL);
            self::assertStringContainsString('Zu viele fehlgeschlagene Anmeldeversuche', self::loginError($page));
            self::assertFalse(LoginForm::isLoggedIn($this->client), 'The right password logged in although the login is throttled.');

            ClockMock::sleep(self::INTERVAL_SECONDS + 1);
            $this->logIn(self::EMAIL);
            self::assertTrue(LoginForm::isLoggedIn($this->client), 'The right password still does not log in after the throttling interval.');
        } finally {
            ClockMock::withClockMock(false);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function blockings(): iterable
    {
        yield 'leaving date passed' => ['left'];
        yield 'login role revoked' => ['revoked'];
    }

    #[Test]
    #[DataProvider('blockings')]
    public function IAM_06_OpenSessionEnds(string $blocking): void
    {
        $this->switchMemberLogin(true);
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $this->logIn(self::EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in.');

        if ($blocking === 'left') {
            self::changeMember($member, static function (MemberInput $input): void {
                $input->periods = [self::period('2019-03-01', '-1 day')];
            });
        } else {
            $this->revokeLoginRole($member);
        }

        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The open session did not end.');
    }

    #[Test]
    public function IAM_06_AccountWorksAgain(): void
    {
        $this->switchMemberLogin(true);
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, leftOn: 'today');

        $this->logIn(self::EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The member cannot log in on the leaving date.');

        self::changeMember($member, static function (MemberInput $input): void {
            $input->periods = [self::period('2019-03-01', '-1 day')];
        });
        $this->logIn(self::EMAIL);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The member logs in the day after the leaving date.');

        self::changeMember($member, static function (MemberInput $input): void {
            $input->periods = [self::period('2019-03-01', '-1 day'), self::period('today')];
        });
        $this->logIn(self::EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The old password does not work after joining again.');

        $this->revokeLoginRole($member);
        $this->logIn(self::EMAIL);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The member logs in without the login role.');

        $this->grantLoginRole($member);
        $this->logIn(self::EMAIL);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The old password does not work after getting the role back.');
    }

    #[Test]
    public function IAM_07_AdministratorAddressLeadsToAdministrator(): void
    {
        $this->switchMemberLogin(true);
        $this->storeLoginMember('Vera', 'Kielholt', AdminFixture::EMAIL);

        $this->logIn(AdminFixture::EMAIL, self::MEMBER_PASSWORD);
        self::assertFalse(LoginForm::isLoggedIn($this->client), "The member's password logged in with the administrator's address.");

        $this->logIn(AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), "The administrator's password does not log in with the administrator's address.");
        self::assertStringContainsString(
            sprintf('Moin %s', self::admin()->displayName()),
            $this->client->getCrawler()->filter('main')->text(),
            'The address did not lead to the administrator.'
        );

        $page = $this->client->request('GET', '/members');
        self::assertResponseStatusCodeSame(200);
        self::assertRows(['Kielholt'], $page);
    }

    #[Test]
    public function IAM_14_DeletingRemovesAccountAndGrants(): void
    {
        $container = self::getContainer();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $other = $this->storeLoginMember('Jan', 'Brandt', 'jan@example.org');
        AccessFixture::grant($container, AccessFixture::role($container, 'Leser', ['members.read']), self::key($member), null);
        self::storeToken($member, 'invitation');
        self::storeToken($member, 'reset');
        self::storeToken($other, 'invitation');

        $this->logInAdmin();
        $this->delete(sprintf('/members/%d/edit', $member->getId()), 'Mitglied löschen');

        $connection = self::connection();
        $count = static fn(string $sql, int|string $value): int => (int) $connection->fetchOne($sql, [$value]);
        self::assertSame(0, $count('SELECT COUNT(*) FROM members__member WHERE id = ?', (int) $member->getId()), 'The member was not deleted.');
        self::assertSame(0, $count('SELECT COUNT(*) FROM login__account WHERE member_id = ?', (int) $member->getId()), 'The account is left.');
        self::assertSame(0, $count('SELECT COUNT(*) FROM login__token WHERE member_id = ?', (int) $member->getId()), 'Tokens are left.');
        self::assertSame(0, $count('SELECT COUNT(*) FROM core__role_grant WHERE principal_key = ?', self::key($member)), 'Role grants are left.');

        self::assertSame(1, $count('SELECT COUNT(*) FROM login__account WHERE member_id = ?', (int) $other->getId()), 'The account of another member is gone.');
        self::assertSame(1, $count('SELECT COUNT(*) FROM login__token WHERE member_id = ?', (int) $other->getId()), 'The token of another member is gone.');
        self::assertCount(1, self::service(RoleGranting::class)->grantsOf(self::key($other)), 'The grant of another member is gone.');
    }

    #[Test]
    public function IAM_08_MemberWithoutFurtherRights(): void
    {
        $this->switchMemberLogin(true);
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        self::changeMember($member, static function (MemberInput $input): void {
            $input->nickname = 'Svenni';
        });

        $this->logIn(self::EMAIL);
        $page = $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Moin Svea Ankerberg', $page->filter('main')->text());
        self::assertEqualsCanonicalizing(['Übersicht', 'Passwort ändern', 'Abmelden'], self::menuEntries($page));

        foreach (['/members', '/finance', '/system/settings', '/system/roles', '/system/areas', '/system/mail', '/system/modules'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(403, $path);
        }
    }

    #[Test]
    public function IAM_08_RoleBringsItsEntries(): void
    {
        $container = self::getContainer();
        $this->switchMemberLogin(true);
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        AccessFixture::grant($container, AccessFixture::role($container, 'Kasse', ['finance.read']), self::key($member), null);

        $this->logIn(self::EMAIL);
        $page = $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        self::assertContains('Finanzen', self::menuEntries($page));
        $financeLinks = array_values(array_filter(
            $page->filter('#sidebar-menu a.nav-link')->extract(['href']),
            static fn(string $href): bool => str_starts_with($href, '/finance'),
        ));
        self::assertNotSame([], $financeLinks, 'The menu has no finance entry.');

        foreach ($financeLinks as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(200, $path);
        }
        $this->client->request('GET', '/members');
        self::assertResponseStatusCodeSame(403, 'The finance role opened the member list.');
    }

    #[Test]
    public function ROLE_08_SwitchFollowsModulesRight(): void
    {
        $container = self::getContainer();
        $this->switchMemberLogin(true);
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        AccessFixture::grant($container, AccessFixture::role($container, 'Technik', ['core.modules.manage']), self::key($member), null);

        $this->logIn(self::EMAIL);
        self::assertContains('Einstellungen', self::menuEntries($this->client->request('GET', '/')), 'The menu has no entry "Einstellungen".');
        $page = $this->client->request('GET', '/system/settings');
        self::assertResponseStatusCodeSame(200);
        $form = self::switchForm($page);
        $form[0]->untick();
        $this->client->submit($form[1]);
        self::assertLessThan(400, $this->client->getResponse()->getStatusCode(), 'The switch was not saved.');

        $this->logInAdmin();
        $box = self::switchForm($this->client->request('GET', '/system/settings'))[0];
        self::assertFalse($box->hasValue(), 'The member did not switch "' . self::SWITCH_LABEL . '" off.');
    }

    /** @return array{ChoiceFormField, Form} the checkbox "Mitglieder-Anmeldung" and its form */
    private static function switchForm(Crawler $page): array
    {
        $labels = $page->filter('label')->reduce(static fn(Crawler $label): bool => str_contains($label->text(), self::SWITCH_LABEL));
        self::assertCount(1, $labels, 'The settings page has no field "' . self::SWITCH_LABEL . '".');
        $checkbox = $page->filter('#' . $labels->attr('for'));
        $formNode = $checkbox->closest('form');
        self::assertNotNull($formNode, 'The switch stands in no form.');
        $form = $formNode->form();
        $field = $form->get((string) $checkbox->attr('name'));
        self::assertInstanceOf(ChoiceFormField::class, $field);

        return [$field, $form];
    }

    /** @return list<string> the entries of the side menu and of the account menu */
    private static function menuEntries(Crawler $page): array
    {
        $texts = array_merge(
            $page->filter('#sidebar-menu .nav-link-title')->each(static fn(Crawler $entry): string => trim($entry->text())),
            $page->filter('.dropdown-menu .dropdown-item')->each(static fn(Crawler $entry): string => trim($entry->text())),
        );

        return array_values(array_unique($texts));
    }

    private static function storeToken(Member $member, string $purpose): void
    {
        self::connection()->insert('login__token', [
            'member_id' => $member->getId(),
            'purpose' => $purpose,
            'token_hash' => hash('sha256', random_bytes(32)),
            'expires_at' => new DateTimeImmutable('+1 day', new DateTimeZone('UTC')),
            'used_at' => null,
        ], ['expires_at' => Types::DATETIME_IMMUTABLE]);
    }
}
