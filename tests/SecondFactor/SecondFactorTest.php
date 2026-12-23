<?php

namespace Vereinshafen\Core\Tests\SecondFactor;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Vereinshafen\Core\Mail\MailTemplates;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleGranting;
use Vereinshafen\Core\SecondFactor\FactorCheck;
use Vereinshafen\Core\SecondFactor\FactorRequiredException;
use Vereinshafen\Core\SecondFactor\SecondFactor;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Core\Security\PrincipalNames;
use Vereinshafen\Core\Settings\SecretBox;
use Vereinshafen\Core\Setup\SetupCompleted;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;
use Vereinshafen\Login\MemberAccountProvider;

final class SecondFactorTest extends LoginTestCase
{
    private const string ADDED = 'core.second_factor_added';
    private const string REMOVED = 'core.second_factor_removed';
    private const string REQUIRING_ROLE = 'Bootswart';
    private const string MEMBER_ADDRESS = 'anna.berg@example.org';

    #[Test]
    public function IAM_12_MailOnAddAndRemove(): void
    {
        $member = $this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS);
        $accounts = [
            'member' => [self::key($member), self::MEMBER_ADDRESS],
            'administrator' => ['admin', AdminFixture::EMAIL],
        ];

        foreach ($accounts as $kind => [$key, $address]) {
            $secret = SecondFactorFixture::newSecret();
            self::assertTrue(
                self::secondFactor()->addTotp($key, $secret, SecondFactorFixture::currentCode($secret), self::plainCodes()),
                sprintf('The %s could not add the authenticator app with its current code.', $kind)
            );
            self::assertSame([self::subject(self::ADDED, $key)], self::subjectsTo($address), sprintf('Adding the app did not mail the %s once at its address.', $kind));

            self::secondFactor()->removeTotp(self::principal($key));
            self::assertSame(
                [self::subject(self::ADDED, $key), self::subject(self::REMOVED, $key)],
                self::subjectsTo($address),
                sprintf('Removing the app did not mail the %s once at its address.', $kind)
            );
        }
    }

    #[Test]
    public function IAM_17_NewCodesEndOldOnes(): void
    {
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        SecondFactorFixture::totp(self::getContainer(), $key);
        $old = SecondFactorFixture::recoveryCodes(self::getContainer(), $key);
        self::assertTrue(self::factorCheck()->useRecoveryCode($key, $old[0]), 'An old code did not work before the new ones.');
        self::assertSame(9, self::secondFactor()->recoveryCodesLeft($key));

        $new = self::secondFactor()->newRecoveryCodes($key);

        self::assertCount(10, $new, 'Not ten new codes were made.');
        self::assertCount(10, array_unique($new), 'The new codes are not all different.');
        self::assertSame(10, self::secondFactor()->recoveryCodesLeft($key), 'The count left is not ten again.');
        foreach (array_slice($old, 1) as $code) {
            self::assertFalse(self::factorCheck()->useRecoveryCode($key, $code), sprintf('The old code %s still works.', $code));
        }
        self::assertTrue(self::factorCheck()->useRecoveryCode($key, $new[0]), 'A new code does not work.');
    }

    /** @return iterable<string, array{bool, bool, bool, bool}> administrator, role in one area, switch of the role, required */
    public static function requiredCases(): iterable
    {
        yield 'member, role with the switch everywhere' => [false, false, true, true];
        yield 'member, role with the switch in one area' => [false, true, true, true];
        yield 'member, roles with the switch off' => [false, false, false, false];
        yield 'administrator holding a role with the switch' => [true, false, true, false];
    }

    #[Test]
    #[DataProvider('requiredCases')]
    public function IAM_18_RequiredFor(bool $administrator, bool $inArea, bool $switchOn, bool $required): void
    {
        $key = $administrator ? 'admin' : self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        $area = $inArea ? AccessFixture::area(self::getContainer(), 'Hafen') : null;
        AccessFixture::grant(self::getContainer(), self::requiringRole($switchOn), $key, $area);

        self::assertSame($required, self::secondFactor()->requiredFor(self::principal($key)));
    }

    #[Test]
    public function IAM_18_SetupRolesDoNotRequire(): void
    {
        $area = AccessFixture::area(self::getContainer(), 'Verein');
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new SetupCompleted((int) $area->getId()));

        $roles = self::service(EntityManagerInterface::class)->getRepository(Role::class)->findAll();
        $names = array_map(static fn(Role $role): string => $role->getName(), $roles);
        self::assertContains('Vorstand', $names, 'The setup created no role "Vorstand".');
        self::assertContains(self::LOGIN_ROLE, $names, 'The setup created no role "Mitglied".');

        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS, withRole: false));
        foreach ($roles as $role) {
            self::assertFalse($role->isSecondFactorRequired(), sprintf('The setup role "%s" requires a second factor.', $role->getName()));
            AccessFixture::grant(self::getContainer(), $role, $key, null);
        }
        self::assertFalse(self::secondFactor()->requiredFor(self::principal($key)), 'A member holding the setup roles must set up a second factor.');
    }

    #[Test]
    public function IAM_18_LastFactorKeptWhileRequired(): void
    {
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        $grant = AccessFixture::grant(self::getContainer(), self::requiringRole(true), $key, null);
        SecondFactorFixture::totp(self::getContainer(), $key);

        try {
            self::secondFactor()->removeTotp(self::principal($key));
            self::fail('The last factor was removed while a role requires one.');
        } catch (FactorRequiredException) {
        }
        self::assertSame(1, SecondFactorFixture::factorCount(self::getContainer(), $key), 'The refused removal removed the factor.');

        self::service(RoleGranting::class)->revoke(self::admin(), (int) $grant->getId());
        self::secondFactor()->removeTotp(self::principal($key));
        self::assertSame(0, SecondFactorFixture::factorCount(self::getContainer(), $key), 'The factor was not removed after the role was revoked.');
    }

    #[Test]
    public function IAM_19_ResetRemovesFactorsAndCodes(): void
    {
        $key = self::key($this->storeLoginMember('Anna', 'Berg', self::MEMBER_ADDRESS));
        $otherKey = self::key($this->storeLoginMember('Bernd', 'Kiel', 'bernd.kiel@example.org'));
        $container = self::getContainer();
        SecondFactorFixture::totp($container, $key);
        SecondFactorFixture::totp($container, $key);
        $codes = SecondFactorFixture::recoveryCodes($container, $key);
        self::assertTrue(self::factorCheck()->useRecoveryCode($key, $codes[0]));
        SecondFactorFixture::totp($container, $otherKey);
        SecondFactorFixture::recoveryCodes($container, $otherKey);

        self::secondFactor()->resetFor($key);

        self::assertFalse(self::secondFactor()->has($key), 'The account still has a factor.');
        self::assertSame(0, SecondFactorFixture::factorCount($container, $key), 'Not every factor was removed.');
        self::assertSame(0, SecondFactorFixture::recoveryCodeCount($container, $key), 'Not every recovery code was removed, used ones included.');
        self::assertSame([self::subject(self::REMOVED, $key)], self::subjectsTo(self::MEMBER_ADDRESS), 'The reset did not mail the account once.');
        self::assertSame(1, SecondFactorFixture::factorCount($container, $otherKey), 'The reset removed the factor of another account.');
        self::assertSame(10, SecondFactorFixture::recoveryCodeCount($container, $otherKey), 'The reset removed recovery codes of another account.');
    }

    private static function secondFactor(): SecondFactor
    {
        return self::service(SecondFactor::class);
    }

    /** A check of the codes on the real clock, as the login step uses it. */
    private static function factorCheck(): FactorCheck
    {
        return new FactorCheck(self::connection(), self::service(SecretBox::class), new NativeClock());
    }

    /** The account behind the key as the application loads it. */
    private static function principal(string $key): PrincipalInterface
    {
        if ($key === 'admin') {
            return self::admin();
        }
        $principal = self::service(MemberAccountProvider::class)->loadByKey($key);
        self::assertNotNull($principal, sprintf('There is no account %s.', $key));

        return $principal;
    }

    /** A role whose switch "Zweiter Faktor ist Pflicht" is as given. */
    private static function requiringRole(bool $switchOn): Role
    {
        $role = AccessFixture::role(self::getContainer(), self::REQUIRING_ROLE, []);
        $role->setSecondFactorRequired($switchOn);

        return self::store($role);
    }

    /** @return list<string> */
    private static function plainCodes(): array
    {
        return array_map(static fn(): string => SecondFactorFixture::newRecoveryCode(), range(1, 10));
    }

    /** The subject of the mail template for the account. */
    private static function subject(string $template, string $key): string
    {
        return self::service(MailTemplates::class)->render($template, ['name' => self::service(PrincipalNames::class)->of($key)])[0];
    }

    /** @return list<string> the subjects of the queued mails to the address, oldest first */
    private static function subjectsTo(string $address): array
    {
        return array_map(strval(...), self::connection()->fetchFirstColumn(
            'SELECT subject FROM core__mail_message WHERE LOWER(recipient) LIKE ? ORDER BY id',
            ['%' . strtolower($address) . '%'],
        ));
    }
}
