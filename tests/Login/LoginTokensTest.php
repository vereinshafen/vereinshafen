<?php

namespace Vereinshafen\Core\Tests\Login;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Login\LoginTokens;
use Vereinshafen\Login\TokenPurpose;
use Vereinshafen\Members\Member\Member;

/** Redeeming a link and ending a member's links are the system's. */
final class LoginTokensTest extends LoginTestCase
{
    private const string EMAIL = 'svea@example.org';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const string LINK_PREFIX = '/login/reset/';

    /** @return iterable<string, array{Closure(ContainerInterface, Member): void, string, bool}> who acts, the method, whether it is served */
    public static function callers(): iterable
    {
        $own = static function (ContainerInterface $container, Member $member): void {
            ActsAs::account($container, 'member:' . $member->getId());
        };
        $administrator = static function (ContainerInterface $container): void {
            ActsAs::administrator($container);
        };
        $system = static function (ContainerInterface $container): void {
            ActsAs::system($container);
        };

        yield 'redeem by the member\'s own account' => [$own, 'redeem', false];
        yield 'redeem by the system' => [$system, 'redeem', true];
        yield 'endAllOf by the administrator' => [$administrator, 'endAllOf', false];
        yield 'endAllOf by the system' => [$system, 'endAllOf', true];
    }

    /** @param Closure(ContainerInterface, Member): void $actAs */
    #[Test]
    #[DataProvider('callers')]
    public function SEC_25_SystemOnly(Closure $actAs, string $method, bool $served): void
    {
        self::saveMailSettings();
        $member = $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $this->requestReset(self::EMAIL);
        $token = substr(self::mailedLink(self::EMAIL, self::LINK_PREFIX), strlen(self::LINK_PREFIX));
        $hash = self::storedHash($member);
        $tokens = self::service(LoginTokens::class);
        $actAs(self::getContainer(), $member);

        $refused = false;
        $redeemed = null;
        try {
            if ($method === 'redeem') {
                $redeemed = $tokens->redeem($token, TokenPurpose::Reset, self::NEW_PASSWORD);
            } else {
                $tokens->endAllOf((int) $member->getId());
            }
        } catch (AccessDeniedException) {
            $refused = true;
        }

        $open = $tokens->memberOf($token, TokenPurpose::Reset);
        if (!$served) {
            self::assertTrue($refused, 'The call was served.');
            self::assertSame($hash, self::storedHash($member), 'The refused call changed the password.');
            self::assertSame($member->getId(), $open, 'The refused call ended the link.');

            return;
        }
        self::assertFalse($refused, 'The call was refused.');
        self::assertNull($open, 'The link is still usable.');
        if ($method === 'redeem') {
            self::assertTrue($redeemed, 'The link was not redeemed.');
            $hasher = self::service(PasswordHasherFactoryInterface::class)->getPasswordHasher(PasswordAuthenticatedUserInterface::class);
            self::assertTrue($hasher->verify((string) self::storedHash($member), self::NEW_PASSWORD), 'The link did not set the password.');
        }
    }

    private static function storedHash(Member $member): ?string
    {
        $hash = self::connection()->fetchOne('SELECT password_hash FROM login__account WHERE member_id = ?', [$member->getId()]);

        return $hash === false || $hash === null ? null : (string) $hash;
    }
}
