<?php

namespace Vereinshafen\Core\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;

/**
 * Base of the tests of the module "login": members and login run, the
 * administrator is logged in with $this->client, and the limit of failed
 * logins starts empty.
 *
 * A member of these tests joined in 2019, holds the role LOGIN_ROLE with the
 * right "Darf sich anmelden" and has the password MEMBER_PASSWORD unless the
 * test says otherwise. The switch "Eigene Daten bearbeiten" is off until the test
 * turns it on with switchSelfService().
 */
abstract class LoginTestCase extends MembersTestCase
{
    public const string LOGIN_RIGHT = 'login.login';
    public const string LOGIN_ROLE = 'Mitglied';
    public const string MEMBER_PASSWORD = 'mein-Passwort-an-Bord';
    public const string SELF_SERVICE_LABEL = 'Eigene Daten bearbeiten';
    public const string RECOVERY_PATH = '/login/recovery';
    public const string RECOVERY_LINK = 'Wiederherstellungscode verwenden';

    private ?Role $loginRole = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginRole = null;

        // Failed logins of earlier tests would count against the same addresses.
        $container = self::getContainer();
        if ($container->has('cache.rate_limiter')) {
            $limits = $container->get('cache.rate_limiter');
            self::assertInstanceOf(CacheItemPoolInterface::class, $limits);
            $limits->clear();
        }
    }

    protected static function modules(): array
    {
        return ['members', 'login'];
    }

    /** The role with the right "Darf sich anmelden", created on first use. */
    protected function loginRole(): Role
    {
        $this->loginRole ??= AccessFixture::role(self::getContainer(), self::LOGIN_ROLE, [self::LOGIN_RIGHT]);

        // A request resets the entity manager, which detaches a role kept from before it.
        return self::stored(Role::class, ['id' => $this->loginRole->getId()]);
    }

    /**
     * Stores a member who joined in 2019 and, unless $withRole is false, holds the login role everywhere.
     *
     * @param string|null $password null: the member has no password
     * @param string|null $leftOn   the leaving date as for period(), e.g. "-1 day"
     */
    protected function storeLoginMember(
        string $firstName,
        string $lastName,
        ?string $email,
        ?string $password = self::MEMBER_PASSWORD,
        ?string $leftOn = null,
        bool $withRole = true,
    ): Member {
        $input = self::input($firstName, $lastName);
        $input->email = $email;
        $input->periods = [self::period('2019-03-01', $leftOn)];
        $member = self::storeMember($input);
        if ($withRole) {
            $this->grantLoginRole($member);
        }
        if ($password !== null) {
            self::setPassword($member, $password);
        }

        return $member;
    }

    protected function grantLoginRole(Member $member): RoleGrant
    {
        return AccessFixture::grant(self::getContainer(), $this->loginRole(), self::key($member), null);
    }

    /** Revokes every grant of the login role from the member, as the administrator. */
    protected function revokeLoginRole(Member $member): void
    {
        $granting = self::service(RoleGranting::class);
        $revoked = 0;
        foreach ($granting->grantsOf(self::key($member)) as $grant) {
            if ($grant->getRole()->getName() === self::LOGIN_ROLE) {
                ActsAs::bySystem(self::getContainer(), static fn() => $granting->revoke((int) $grant->getId()));
                ++$revoked;
            }
        }
        self::assertGreaterThan(0, $revoked, 'The member does not hold the login role.');
    }

    /** The password of the member's account, stored as the login module stores it; the account is created when missing. */
    protected static function setPassword(Member $member, string $password): void
    {
        $hasher = self::service(PasswordHasherFactoryInterface::class)->getPasswordHasher(PasswordAuthenticatedUserInterface::class);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $connection = self::connection();
        $values = ['password_hash' => $hasher->hash($password), 'password_set_at' => $now];
        $types = ['password_set_at' => Types::DATETIME_IMMUTABLE, 'created_at' => Types::DATETIME_IMMUTABLE];
        if ($connection->fetchOne('SELECT COUNT(*) FROM login__account WHERE member_id = ?', [$member->getId()]) > 0) {
            $connection->update('login__account', $values, ['member_id' => $member->getId()], $types);
        } else {
            $connection->insert('login__account', $values + ['member_id' => $member->getId(), 'created_at' => $now], $types);
        }
    }

    /**
     * Changes the member through the members module, acting as the system whoever is logged in.
     *
     * @param callable(MemberInput): void $change
     */
    protected static function changeMember(Member $member, callable $change): void
    {
        $stored = self::stored(Member::class, ['id' => $member->getId()]);
        $input = MemberInput::of($stored);
        $change($input);
        ActsAs::bySystem(self::getContainer(), static fn(): mixed => self::service(MemberService::class)->update($stored, $input));
    }

    /** Turns the switch "Eigene Daten bearbeiten" on or off in its card on /system/settings, as the administrator; the client stays logged in as the administrator. */
    protected function switchSelfService(bool $on): void
    {
        $this->logInAdmin();
        $this->switchSetting(self::SELF_SERVICE_LABEL, $on);
    }

    /** Ticks or unticks the switch with the label on /system/settings as whoever the client is logged in as, and saves its card. */
    protected function switchSetting(string $label, bool $on): void
    {
        $page = $this->client->request('GET', '/system/settings');
        self::assertResponseStatusCodeSame(200);
        [$field, $form] = self::settingsSwitch($page, $label);
        $on ? $field->tick() : $field->untick();
        $this->client->submit($form);
        self::assertLessThan(400, $this->client->getResponse()->getStatusCode(), 'The switch "' . $label . '" was not saved.');
        LoginForm::followRedirects($this->client);
    }

    /**
     * The checkbox with the label on the settings page and the form of its card.
     *
     * @return array{ChoiceFormField, Form}
     */
    protected static function settingsSwitch(Crawler $page, string $label): array
    {
        $labels = self::settingsLabels($page, $label);
        self::assertCount(1, $labels, 'The settings page has no field "' . $label . '".');
        $checkbox = $page->filter('#' . $labels->attr('for'));
        self::assertCount(1, $checkbox, 'The label "' . $label . '" belongs to no field.');
        $formNode = $checkbox->closest('form');
        self::assertNotNull($formNode, 'The switch stands in no form.');

        $form = $formNode->form();
        $field = $form->get((string) $checkbox->attr('name'));
        self::assertInstanceOf(ChoiceFormField::class, $field);

        return [$field, $form];
    }

    /** The labels on the page that hold the text, compared without regard to case. */
    protected static function settingsLabels(Crawler $page, string $label): Crawler
    {
        return $page->filter('label')->reduce(static fn(Crawler $node): bool => mb_stripos($node->text(), $label) !== false);
    }

    /** Ends the client's session and logs it in as the administrator. */
    protected function logInAdmin(): void
    {
        $this->client->restart();
        $this->client->loginUser(self::admin(), AdminFixture::FIREWALL);
    }

    /** Ends the client's session and logs in through the login form; returns the page the form leads to. */
    protected function logIn(string $login, string $password = self::MEMBER_PASSWORD): Crawler
    {
        $this->client->restart();

        return LoginForm::submit($this->client, $login, $password);
    }

    /** The error the login page shows, empty when there is none. */
    protected static function loginError(Crawler $page): string
    {
        $alerts = $page->filter('.alert-danger');

        return $alerts->count() === 0 ? '' : trim($alerts->text());
    }

    /** The message of a refused login for an address nobody has, to compare others with. */
    protected function unknownAccountError(): string
    {
        $error = self::loginError($this->logIn('niemand@example.org', 'irgendein-Passwort'));
        self::assertNotSame('', $error, 'A refused login shows no error.');

        return $error;
    }

    /**
     * The path of the link in the newest queued mail to the address.
     *
     * @param string $prefix the path the link starts with, e.g. "/login/invitation/"
     */
    protected static function mailedLink(string $address, string $prefix): string
    {
        $bodies = self::connection()->fetchFirstColumn(
            'SELECT body FROM core__mail_message WHERE recipient LIKE ? ORDER BY id DESC',
            ['%' . $address . '%'],
        );
        self::assertNotSame([], $bodies, sprintf('No mail to %s is queued.', $address));
        $pattern = '#' . preg_quote($prefix, '#') . '[A-Za-z0-9_\-]+#';
        self::assertSame(1, preg_match($pattern, (string) $bodies[0], $match), 'The mail holds no link.');

        return $match[0];
    }

    /** Ends the client's session, opens the link of an invitation or reset mail and submits the new password twice; returns the answer. */
    protected function setPasswordWith(string $link, string $password): Crawler
    {
        $this->client->restart();
        $fields = self::passwordFields($this->client->request('GET', $link));
        self::assertCount(2, $fields, 'The page of the link does not ask for the new password twice.');
        $formNode = $fields->first()->closest('form');
        self::assertNotNull($formNode, 'The password fields stand in no form.');
        $values = [];
        foreach ($fields->extract(['name']) as $name) {
            $values[$name] = $password;
        }

        return $this->client->submit($formNode->form(), $values);
    }

    protected static function passwordFields(Crawler $page): Crawler
    {
        return $page->filter('input[type="password"]');
    }

    /** @return non-empty-string */
    protected static function key(Member $member): string
    {
        return 'member:' . $member->getId();
    }

    protected static function admin(): Admin
    {
        return self::stored(Admin::class, ['email' => AdminFixture::EMAIL]);
    }

    /** Requests a new password for the address on the page linked from the login page; returns the answer. */
    protected function requestReset(string $address): Crawler
    {
        $this->client->restart();
        $login = $this->client->request('GET', '/login');
        $links = $login->filter('a')->reduce(static fn(Crawler $link): bool => str_contains($link->text(), 'Passwort vergessen'));
        self::assertCount(1, $links, 'The login page has no link "Passwort vergessen".');
        $page = $this->client->click($links->link());
        self::assertResponseStatusCodeSame(200);

        $fields = $page->filter('form input[type="email"], form input[name*="email"]');
        self::assertGreaterThan(0, $fields->count(), 'The page has no address field.');
        $formNode = $fields->first()->closest('form');
        self::assertNotNull($formNode);
        $this->client->submit($formNode->form(), [(string) $fields->first()->attr('name') => $address]);

        return LoginForm::followRedirects($this->client);
    }

    /** The text of the answer of requestReset() without the address, which the page may repeat in any case. */
    protected static function answer(Crawler $page, string $address): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_ireplace($address, '', $page->filter('body')->text())));
    }

    /** Follows "Wiederherstellungscode verwenden" from the code page of the second step and sends the code in the one text field there; returns the page it leads to. */
    protected function submitRecoveryCode(Crawler $codePage, string $code): Crawler
    {
        $links = $codePage->filter('a')->reduce(static fn(Crawler $link): bool => trim($link->text()) === self::RECOVERY_LINK);
        self::assertCount(1, $links, 'The code page has no link "' . self::RECOVERY_LINK . '".');
        $page = $this->client->click($links->link());
        self::assertSame(self::RECOVERY_PATH, $this->client->getRequest()->getPathInfo(), 'The link does not lead to the recovery page.');

        $fields = $page->filter('form input:not([type="hidden"]):not([type="checkbox"]):not([type="password"]):not([type="submit"])');
        self::assertCount(1, $fields, 'The recovery page has not exactly one text field.');
        $form = $fields->closest('form');
        self::assertNotNull($form);
        $this->client->submit($form->form(), [(string) $fields->attr('name') => $code]);

        return LoginForm::followRedirects($this->client);
    }
}
