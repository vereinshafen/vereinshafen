<?php

namespace Vereinshafen\Core\Tests\Login;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Vereinshafen\Core\Security\AdminPassword;
use Vereinshafen\Core\Security\ChangePasswordType;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\RefusedMessage;
use Vereinshafen\Login\LoginTokens;
use Vereinshafen\Login\MemberPasswords;
use Vereinshafen\Login\TokenPurpose;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberNotFoundException;

/** The passwords of members: set by the member or the system, a hash only by the system, never too short, only for a member who exists. */
final class MemberPasswordsTest extends LoginTestCase
{
    private const string EMAIL = 'svea@example.org';
    private const string OTHER_EMAIL = 'jan@example.org';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';

    /** @return iterable<string, array{Closure(ContainerInterface, Member, Member): void, string, bool}> who acts (container, the member, another member), the method, whether it is served */
    public static function callers(): iterable
    {
        $own = static function (ContainerInterface $container, Member $member): void {
            ActsAs::account($container, 'member:' . $member->getId());
        };
        $otherWithEveryRight = static function (ContainerInterface $container, Member $member, Member $other): void {
            ActsAs::accountWithEveryRight($container, 'member:' . $other->getId());
        };
        $administrator = static function (ContainerInterface $container): void {
            ActsAs::administrator($container);
        };
        $system = static function (ContainerInterface $container): void {
            ActsAs::system($container);
        };

        yield 'set by the own account' => [$own, 'set', true];
        yield 'set by another member holding every right' => [$otherWithEveryRight, 'set', false];
        yield 'set by the administrator' => [$administrator, 'set', false];
        yield 'set by the system' => [$system, 'set', true];
        yield 'setHash by the own account' => [$own, 'setHash', false];
        yield 'setHash by the system' => [$system, 'setHash', true];
    }

    /** @param Closure(ContainerInterface, Member, Member): void $actAs */
    #[Test]
    #[DataProvider('callers')]
    public function SEC_25_OwnOrSystem(Closure $actAs, string $method, bool $served): void
    {
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $other = $this->storeLoginMember('Jan', 'Brandt', self::OTHER_EMAIL);
        $hash = self::storedHash($member);
        $actAs(self::getContainer(), $member, $other);

        $refused = false;
        try {
            if ($method === 'set') {
                self::passwords()->set((int) $member->getId(), self::NEW_PASSWORD);
            } else {
                self::passwords()->setHash((int) $member->getId(), self::hasher()->hash(self::NEW_PASSWORD));
            }
        } catch (AccessDeniedException) {
            $refused = true;
        }

        if ($served) {
            self::assertFalse($refused, 'The call was refused.');
            self::assertTrue(self::hasher()->verify((string) self::storedHash($member), self::NEW_PASSWORD), 'The new password was not stored.');

            return;
        }
        self::assertTrue($refused, 'The call was served.');
        self::assertSame($hash, self::storedHash($member), 'The refused call changed the password.');
    }

    #[Test]
    public function SEC_26_TooShort(): void
    {
        self::saveMailSettings();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $this->requestReset(self::EMAIL);
        $token = substr(self::mailedLink(self::EMAIL, '/login/reset/'), strlen('/login/reset/'));
        $hash = self::storedHash($member);
        $short = str_repeat('a', AdminPassword::MIN_LENGTH - 1);
        $shown = self::shownByForm($short);

        ActsAs::account(self::getContainer(), 'member:' . $member->getId());
        self::assertRefusedLikeForm($shown, static fn() => self::passwords()->set((int) $member->getId(), $short));
        self::assertSame($hash, self::storedHash($member), 'The refused password was stored.');

        ActsAs::system(self::getContainer());
        $tokens = self::service(LoginTokens::class);
        self::assertRefusedLikeForm($shown, static fn() => $tokens->redeem($token, TokenPurpose::Reset, $short));
        self::assertSame($hash, self::storedHash($member), 'The refused password was stored through the link.');
        self::assertTrue($tokens->redeem($token, TokenPurpose::Reset, self::NEW_PASSWORD), 'The refused password used up the link.');
        self::assertTrue(self::hasher()->verify((string) self::storedHash($member), self::NEW_PASSWORD), 'The link did not set the password.');
    }

    /** @return iterable<string, array{string}> */
    public static function ways(): iterable
    {
        yield 'set' => ['set'];
        yield 'setHash' => ['setHash'];
    }

    #[Test]
    #[DataProvider('ways')]
    public function SEC_26_MemberExists(string $method): void
    {
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $unknown = (int) $member->getId() + 1000;
        $accounts = (int) self::connection()->fetchOne('SELECT COUNT(*) FROM login__account');
        ActsAs::system(self::getContainer());

        $refused = false;
        try {
            if ($method === 'set') {
                self::passwords()->set($unknown, self::NEW_PASSWORD);
            } else {
                self::passwords()->setHash($unknown, self::hasher()->hash(self::NEW_PASSWORD));
            }
        } catch (MemberNotFoundException) {
            $refused = true;
        }

        self::assertTrue($refused, 'The password of a member who does not exist was not refused.');
        self::assertSame($accounts, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM login__account'), 'An account was created.');
    }

    /** @return list<string> the errors ChangePasswordType shows at new_password for the password */
    private static function shownByForm(string $password): array
    {
        ActsAs::administrator(self::getContainer());
        $form = self::service(FormFactoryInterface::class)->create(ChangePasswordType::class, null, ['csrf_protection' => false]);
        $form->submit(['current_password' => AdminFixture::PASSWORD, 'new_password' => ['first' => $password, 'second' => $password]]);
        $shown = array_map(static fn(FormError $error): string => $error->getMessage(), iterator_to_array($form->get('new_password')->getErrors(true), false));
        self::assertNotSame([], $shown, 'The form takes the password; the case does not show a rule.');

        return $shown;
    }

    /**
     * @param list<string>      $shown
     * @param callable(): mixed $call
     */
    private static function assertRefusedLikeForm(array $shown, callable $call): void
    {
        $refusal = null;
        try {
            $call();
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        }
        self::assertNotNull($refusal, 'The service took a password the form refuses.');
        self::assertSame(['new_password'], array_keys($refusal->fields), 'The refusal is not at the field of the form.');
        $rules = self::service(InputRules::class);
        self::assertSame($shown, array_map(static fn(RefusedMessage $message): string => $rules->text($message), $refusal->of('new_password')));
    }

    private static function passwords(): MemberPasswords
    {
        return self::service(MemberPasswords::class);
    }

    private static function hasher(): PasswordHasherInterface
    {
        return self::service(PasswordHasherFactoryInterface::class)->getPasswordHasher(PasswordAuthenticatedUserInterface::class);
    }

    private static function storedHash(Member $member): ?string
    {
        $hash = self::connection()->fetchOne('SELECT password_hash FROM login__account WHERE member_id = ?', [$member->getId()]);

        return $hash === false || $hash === null ? null : (string) $hash;
    }
}
