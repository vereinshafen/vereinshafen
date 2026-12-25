<?php

namespace Vereinshafen\Core\Tests\Login;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Login\LoginLinks;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberNotFoundException;

/** Invitation and reset links: who may issue them, and only for a member who exists and may log in. */
final class LoginLinksTest extends LoginTestCase
{
    private const string EMAIL = 'svea@example.org';
    private const string ACTOR_KEY = 'member:actor';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const string CLIENT = '192.0.2.10';
    private const string INVITATION_PREFIX = '/login/invitation/';
    private const string RESET_PREFIX = '/login/reset/';

    /** @return iterable<string, array{Closure(ContainerInterface): void, bool}> who acts, whether it is served */
    public static function inviters(): iterable
    {
        yield 'members.read without a grantable role' => [static function (ContainerInterface $container): void {
            ActsAs::account($container, self::ACTOR_KEY, ['members.read']);
        }, false];
        yield 'may grant without members.read' => [static function (ContainerInterface $container): void {
            self::grantGranter($container);
            ActsAs::account($container, self::ACTOR_KEY);
        }, false];
        yield 'nobody' => [static function (ContainerInterface $container): void {
            ActsAs::nobody($container);
        }, false];
        yield 'members.read and a grantable role' => [static function (ContainerInterface $container): void {
            self::grantGranter($container);
            ActsAs::account($container, self::ACTOR_KEY, ['members.read']);
        }, true];
    }

    /** @param Closure(ContainerInterface): void $actAs */
    #[Test]
    #[DataProvider('inviters')]
    public function SEC_25_Invitation(Closure $actAs, bool $served): void
    {
        self::saveMailSettings();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, password: null);
        $mails = self::mailIds();
        $actAs(self::getContainer());

        $refused = false;
        try {
            self::links()->invite((int) $member->getId());
        } catch (AccessDeniedException) {
            $refused = true;
        }

        if (!$served) {
            self::assertTrue($refused, 'The invitation was sent.');
            self::assertSame(0, self::tokenCount(), 'A link was stored.');
            self::assertSame($mails, self::mailIds(), 'A mail was queued.');

            return;
        }
        self::assertFalse($refused, 'The invitation was refused.');
        self::assertCount(count($mails) + 1, self::mailIds(), 'Not exactly one mail was queued.');
        $link = self::mailedLink(self::EMAIL, self::INVITATION_PREFIX);
        $this->client->restart();
        self::assertCount(2, self::passwordFields($this->client->request('GET', $link)), 'The link does not open the page to set a password.');
    }

    /** @return iterable<string, array{Closure(ContainerInterface): void, bool}> who acts, whether it is served */
    public static function resetters(): iterable
    {
        yield 'an account holding every right' => [static function (ContainerInterface $container): void {
            ActsAs::accountWithEveryRight($container, self::ACTOR_KEY);
        }, false];
        yield 'the administrator' => [static function (ContainerInterface $container): void {
            ActsAs::administrator($container);
        }, false];
        yield 'the system' => [static function (ContainerInterface $container): void {
            ActsAs::system($container);
        }, true];
    }

    /** @param Closure(ContainerInterface): void $actAs */
    #[Test]
    #[DataProvider('resetters')]
    public function SEC_25_ResetBySystemOnly(Closure $actAs, bool $served): void
    {
        self::saveMailSettings();
        $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $mails = self::mailIds();
        $actAs(self::getContainer());

        $refused = false;
        try {
            self::links()->sendReset(self::EMAIL, self::CLIENT);
        } catch (AccessDeniedException) {
            $refused = true;
        }

        if (!$served) {
            self::assertTrue($refused, 'The reset link was sent.');
            self::assertSame(0, self::tokenCount(), 'A link was stored.');
            self::assertSame($mails, self::mailIds(), 'A mail was queued.');

            return;
        }
        self::assertFalse($refused, 'The reset was refused.');
        self::assertCount(count($mails) + 1, self::mailIds(), 'Not exactly one mail was queued.');
        $this->setPasswordWith(self::mailedLink(self::EMAIL, self::RESET_PREFIX), self::NEW_PASSWORD);
        self::assertResponseRedirects('/login');
        $this->logIn(self::EMAIL, self::NEW_PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The link did not set the password.');
    }

    /** @return iterable<string, array{string}> */
    public static function mayNotLogIn(): iterable
    {
        yield 'invite of an unknown id' => ['unknown'];
        yield 'invite of a member who has left' => ['left'];
        yield 'invite of a member without e-mail' => ['no address'];
        yield 'invite of a member without the login right' => ['no right'];
        yield 'sendReset for the address of a member who has left' => ['reset left'];
    }

    #[Test]
    #[DataProvider('mayNotLogIn')]
    public function SEC_26_MayLogIn(string $case): void
    {
        self::saveMailSettings();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL, password: null);
        if ($case === 'left' || $case === 'reset left') {
            self::changeMember($member, static function (MemberInput $input): void {
                $input->periods = [self::period('2019-03-01', '-1 day')];
            });
        } elseif ($case === 'no address') {
            self::changeMember($member, static function (MemberInput $input): void {
                $input->email = null;
            });
        } elseif ($case === 'no right') {
            $this->revokeLoginRole($member);
        }
        $mails = self::mailIds();

        if ($case === 'reset left') {
            ActsAs::system(self::getContainer());
            self::links()->sendReset(self::EMAIL, self::CLIENT);
            self::assertSame($mails, self::mailIds(), 'A mail was queued.');
            self::assertSame(0, self::tokenCount(), 'A link was stored.');

            return;
        }

        ActsAs::administrator(self::getContainer());
        $expected = $case === 'unknown' ? MemberNotFoundException::class : AccessDeniedException::class;
        $thrown = null;
        try {
            self::links()->invite($case === 'unknown' ? (int) $member->getId() + 1000 : (int) $member->getId());
        } catch (MemberNotFoundException|AccessDeniedException $caught) {
            $thrown = $caught;
        }
        self::assertInstanceOf($expected, $thrown, 'The invitation was not refused as expected.');
        self::assertSame($mails, self::mailIds(), 'A mail was queued.');
        self::assertSame(0, self::tokenCount(), 'A link was stored.');
    }

    /** Gives the actor a role that may grant every role, made by the system. */
    private static function grantGranter(ContainerInterface $container): void
    {
        ActsAs::bySystem($container, static function () use ($container): void {
            $granter = self::service(RoleService::class)->create('Rollenvergabe', ['core.roles.grant'], true);
            AccessFixture::grant($container, $granter, self::ACTOR_KEY, null);
        });
    }

    private static function links(): LoginLinks
    {
        return self::service(LoginLinks::class);
    }

    private static function tokenCount(): int
    {
        return (int) self::connection()->fetchOne('SELECT COUNT(*) FROM login__token');
    }
}
