<?php

namespace Vereinshafen\Core\Tests\SecondFactor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\SecondFactor\SecondFactor;
use Vereinshafen\Core\SecondFactor\SecurityKeys;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\LoginTestCase;
use Vereinshafen\Core\Tests\Support\SecondFactorFixture;
use Vereinshafen\Core\Tests\Support\SecurityKeyFixture;
use Vereinshafen\Login\MemberAccountProvider;
use Vereinshafen\Login\MemberPrincipal;

final class SecondFactorRightsTest extends LoginTestCase
{
    private const string OWN = 'the own account';
    private const string OTHER = 'another account with every right';
    private const string SYSTEM = 'the system';

    protected function setUp(): void
    {
        // Keys exist only with an https APP_URL; the kernel of the test boots in parent::setUp().
        SecurityKeyFixture::useAppUrl();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        SecurityKeyFixture::restoreAppUrl();
    }

    /** @return iterable<string, array{'addTotp'|'removeTotp'|'addKey'|'removeKey'|'newRecoveryCodes', self::OWN|self::OTHER|self::SYSTEM}> method, who acts */
    public static function ownAccountCases(): iterable
    {
        foreach (['addTotp', 'removeTotp', 'addKey', 'removeKey', 'newRecoveryCodes'] as $method) {
            foreach ([self::OWN, self::OTHER, self::SYSTEM] as $actor) {
                yield sprintf('%s by %s', $method, $actor) => [$method, $actor];
            }
        }
    }

    /**
     * @param 'addTotp'|'removeTotp'|'addKey'|'removeKey'|'newRecoveryCodes' $method
     * @param self::OWN|self::OTHER|self::SYSTEM                             $actor
     */
    #[Test]
    #[DataProvider('ownAccountCases')]
    public function SEC_23_OwnAccount(string $method, string $actor): void
    {
        $container = self::getContainer();
        $owner = self::principal(self::key($this->storeLoginMember('Anna', 'Berg', 'anna.berg@example.org')));
        $otherKey = 'member:' . $this->storeLoginMember('Bernd', 'Kiel', 'bernd.kiel@example.org')->getId();
        $key = $owner->key();
        $secondFactor = self::service(SecondFactor::class);

        // What the call works on, prepared as the owner; how much of it there is afterwards.
        ActsAs::principal($container, $owner);
        [$call, $count, $before, $after] = match ($method) {
            'addTotp' => (static function () use ($secondFactor, $key): array {
                $secret = SecondFactorFixture::newSecret();

                return [
                    static fn(): mixed => $secondFactor->addTotp($key, $secret, SecondFactorFixture::currentCode($secret), self::plainCodes()),
                    static fn(): int => $secondFactor->hasTotp($key) ? 1 : 0,
                    0,
                    1,
                ];
            })(),
            'removeTotp' => (static function () use ($container, $secondFactor, $owner, $key): array {
                SecondFactorFixture::totp($container, $key);

                return [
                    static function () use ($secondFactor, $owner): void {
                        $secondFactor->removeTotp($owner);
                    },
                    static fn(): int => SecondFactorFixture::factorCount($container, $key),
                    1,
                    0,
                ];
            })(),
            'addKey' => (static function () use ($secondFactor, $owner, $key): array {
                $challenge = SecurityKeys::newChallenge();
                $registration = SecurityKeyFixture::create()->registrationFor($secondFactor->keyCreationOptions($owner, $challenge));

                return [
                    static fn(): mixed => $secondFactor->addKey($owner, 'Schlüssel am Bund', $challenge, $registration, self::plainCodes()),
                    static fn(): int => count($secondFactor->keys($key)),
                    0,
                    1,
                ];
            })(),
            'removeKey' => (static function () use ($container, $secondFactor, $owner, $key): array {
                $id = SecurityKeyFixture::create()->store($container, $key);

                return [
                    static function () use ($secondFactor, $owner, $id): void {
                        $secondFactor->removeKey($owner, $id);
                    },
                    static fn(): int => count($secondFactor->keys($key)),
                    1,
                    0,
                ];
            })(),
            'newRecoveryCodes' => (static function () use ($container, $secondFactor, $key): array {
                SecondFactorFixture::totp($container, $key);
                SecondFactorFixture::recoveryCodes($container, $key, 3);

                return [
                    static fn(): mixed => $secondFactor->newRecoveryCodes($key),
                    static fn(): int => SecondFactorFixture::recoveryCodeCount($container, $key),
                    3,
                    10,
                ];
            })(),
        };
        self::assertSame($before, $count(), 'The preparation did not leave what the call works on.');

        match ($actor) {
            self::OWN => ActsAs::principal($container, $owner),
            self::OTHER => ActsAs::accountWithEveryRight($container, $otherKey),
            self::SYSTEM => ActsAs::system($container),
        };
        $served = self::served($call);

        if ($actor === self::OWN) {
            self::assertTrue($served, sprintf('%s of the own account was refused.', $method));
            self::assertSame($after, $count(), sprintf('%s of the own account did not change it.', $method));
        } else {
            self::assertFalse($served, sprintf('%s of an account was served for %s.', $method, $actor));
            self::assertSame($before, $count(), sprintf('%s for %s changed the account although it was refused.', $method, $actor));
        }
    }

    /** @return iterable<string, array{'resetFor'|'forget', 'without the right'|'with the right'|'the administrator'|'the system'|'with the right, for the administrator'|'the system, for the administrator', bool}> method, who acts, served */
    public static function resetAndForgetCases(): iterable
    {
        yield 'resetFor without the right' => ['resetFor', 'without the right', false];
        yield 'resetFor with the right' => ['resetFor', 'with the right', true];
        yield 'resetFor of the administrator with the right' => ['resetFor', 'with the right, for the administrator', false];
        yield 'resetFor of the administrator by the system' => ['resetFor', 'the system, for the administrator', true];
        yield 'forget by the administrator' => ['forget', 'the administrator', false];
        yield 'forget by the system' => ['forget', 'the system', true];
    }

    /**
     * @param 'resetFor'|'forget'                                                                                                                               $method
     * @param 'without the right'|'with the right'|'the administrator'|'the system'|'with the right, for the administrator'|'the system, for the administrator' $actor
     */
    #[Test]
    #[DataProvider('resetAndForgetCases')]
    public function SEC_23_ResetAndForget(string $method, string $actor, bool $expected): void
    {
        $container = self::getContainer();
        $key = self::key($this->storeLoginMember('Anna', 'Berg', 'anna.berg@example.org'));
        $actingKey = 'member:' . $this->storeLoginMember('Bernd', 'Kiel', 'bernd.kiel@example.org')->getId();
        if (str_ends_with($actor, ', for the administrator')) {
            $key = 'admin';
        }
        SecondFactorFixture::totp($container, $key);
        $secondFactor = self::service(SecondFactor::class);

        match ($actor) {
            'with the right, for the administrator' => ActsAs::account($container, $actingKey, [CoreRights::SECOND_FACTOR_RESET]),
            'the system, for the administrator' => ActsAs::system($container),
            'without the right' => ActsAs::account($container, $actingKey, array_values(array_diff(ActsAs::everyRight($container), [CoreRights::SECOND_FACTOR_RESET]))),
            'with the right' => ActsAs::account($container, $actingKey, [CoreRights::SECOND_FACTOR_RESET]),
            'the administrator' => ActsAs::administrator($container),
            'the system' => ActsAs::system($container),
        };
        $served = self::served(match ($method) {
            'resetFor' => static function () use ($secondFactor, $key): void {
                $secondFactor->resetFor($key);
            },
            'forget' => static function () use ($secondFactor, $key): void {
                $secondFactor->forget($key);
            },
        });

        self::assertSame($expected, $served, sprintf('%s by %s was %s.', $method, $actor, $served ? 'served' : 'refused'));
        self::assertSame($expected ? 0 : 1, SecondFactorFixture::factorCount($container, $key), sprintf('%s by %s left the wrong number of factors.', $method, $actor));
    }

    /** @param callable(): mixed $call true: served, false: refused with AccessDeniedException */
    private static function served(callable $call): bool
    {
        try {
            $call();
        } catch (AccessDeniedException) {
            return false;
        }

        return true;
    }

    /** The account behind the key as the application loads it. */
    private static function principal(string $key): MemberPrincipal
    {
        $principal = self::service(MemberAccountProvider::class)->loadByKey($key);
        self::assertNotNull($principal, sprintf('There is no account %s.', $key));

        return $principal;
    }

    /** @return list<string> */
    private static function plainCodes(): array
    {
        return array_map(static fn(): string => SecondFactorFixture::newRecoveryCode(), range(1, 10));
    }
}
