<?php

namespace Vereinshafen\Core\Tests\Access;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\SystemPrincipal;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

final class ActorTest extends KernelTestCase
{
    private const string ACCOUNT = 'member:7';
    private const string OTHER_ACCOUNT = 'member:8';

    /** @return iterable<string, array{bool, bool, bool, string|null}> scope open, a request, an account logged in, the key of who acts (null: nobody) */
    public static function situations(): iterable
    {
        yield 'scope open gives system' => [true, true, false, 'system'];
        yield 'scope open while an account is logged in gives system' => [true, true, true, 'system'];
        yield 'an account logged in gives that account' => [false, true, true, self::ACCOUNT];
        yield 'no request on the command line gives system' => [false, false, false, 'system'];
        yield 'a request without login gives nobody' => [false, true, false, null];
    }

    #[Test]
    #[DataProvider('situations')]
    public function SEC_20_WhoActs(bool $scopeOpen, bool $request, bool $loggedIn, ?string $expected): void
    {
        if ($request) {
            self::pushRequest();
        }
        if ($loggedIn) {
            self::logIn(new TestPrincipal(self::ACCOUNT));
        }

        $actor = self::actor();
        $principal = $scopeOpen ? self::scope()->run(static fn() => $actor->principal()) : $actor->principal();

        self::assertSame($expected, $principal?->key());
        if ($expected === SystemPrincipal::KEY) {
            self::assertInstanceOf(SystemPrincipal::class, $principal);
        }
    }

    /**
     * Each call: the method of Actor, its arguments ("area" stands for the area the account holds the right in) and
     * whether it serves (true) or refuses (false).
     *
     * @return iterable<string, array{string, list<array{string, list<string|null>, bool}>}>
     */
    public static function checks(): iterable
    {
        yield 'nobody refused by require, requireOwn and requireSystem' => ['nobody', [
            ['require', [TestRightProvider::READ, null], false],
            ['requireOwn', [self::ACCOUNT], false],
            ['requireSystem', [], false],
        ]];
        yield 'an account without the right refused' => ['account', [
            ['require', [TestRightProvider::READ, 'area'], false],
            ['require', [TestRightProvider::READ, null], false],
        ]];
        yield 'an account with the right served in the area and in any area for null' => ['account with the right', [
            ['require', [TestRightProvider::READ, 'area'], true],
            ['require', [TestRightProvider::READ, null], true],
        ]];
        yield 'the system served by require and requireSystem and refused by requireOwn' => ['system', [
            ['require', [TestRightProvider::READ, 'area'], true],
            ['requireSystem', [], true],
            ['requireOwn', [self::ACCOUNT], false],
        ]];
        yield 'an account served by requireOwn for its own key and refused for another' => ['account', [
            ['requireOwn', [self::ACCOUNT], true],
            ['requireOwn', [self::OTHER_ACCOUNT], false],
        ]];
        yield 'an account refused by requireSystem' => ['account', [
            ['requireSystem', [], false],
        ]];
    }

    /** @param list<array{string, list<string|null>, bool}> $calls */
    #[Test]
    #[DataProvider('checks')]
    public function SEC_20_Checks(string $who, array $calls): void
    {
        $container = self::getContainer();
        $area = AccessFixture::area($container, 'Jugend');
        $areaId = $area->getId();
        self::assertNotNull($areaId);
        if ($who === 'account with the right') {
            AccessFixture::grant($container, AccessFixture::role($container, 'Leser', [TestRightProvider::READ]), self::ACCOUNT, $area);
        }
        // The system acts on the command line without a request; everyone else in a request.
        if ($who !== 'system') {
            self::pushRequest();
        }
        if ($who !== 'nobody' && $who !== 'system') {
            self::logIn(new TestPrincipal(self::ACCOUNT));
        }
        $actingKey = $who === 'system' ? SystemPrincipal::KEY : self::ACCOUNT;

        $actor = self::actor();
        foreach ($calls as [$method, $arguments, $serves]) {
            if ($method === 'require' && $arguments[1] === 'area') {
                $arguments[1] = $areaId;
            }
            $call = sprintf('%s(%s) for %s', $method, implode(', ', array_map(static fn($argument): string => var_export($argument, true), $arguments)), $who);
            try {
                $principal = $actor->{$method}(...$arguments);
            } catch (AccessDeniedException) {
                self::assertFalse($serves, $call . ' was refused.');

                continue;
            }
            self::assertTrue($serves, $call . ' was served.');
            self::assertSame($actingKey, $principal->key(), $call . ' returned another principal.');
        }
    }

    #[Test]
    public function SEC_20_ScopeEnds(): void
    {
        self::pushRequest();
        $actor = self::actor();
        $scope = self::scope();
        self::assertFalse($scope->isOpen());
        self::assertNull($actor->principal());

        $result = $scope->run(function () use ($scope, $actor): string {
            self::assertTrue($scope->isOpen());
            $scope->run(static fn() => self::assertSame(SystemPrincipal::KEY, self::keyOf($actor)));
            self::assertTrue($scope->isOpen(), 'The nested scope closed the outer one.');
            self::assertSame(SystemPrincipal::KEY, self::keyOf($actor), 'After the nested scope the system no longer acts.');

            return 'done';
        });
        self::assertSame('done', $result);
        self::assertFalse($scope->isOpen(), 'The scope is still open after its callback.');
        self::assertNull($actor->principal(), 'The system still acts after the scope.');

        $thrown = new RuntimeException('Leck im Rumpf');
        try {
            $scope->run(static fn() => self::raise($thrown));
            self::fail('The exception of the callback did not reach the caller.');
        } catch (RuntimeException $caught) {
            self::assertSame($thrown, $caught);
        }
        self::assertFalse($scope->isOpen(), 'The scope is still open after its callback threw.');
        self::assertNull($actor->principal(), 'The system still acts after the callback threw.');
    }

    private static function actor(): Actor
    {
        $actor = self::getContainer()->get(Actor::class);
        self::assertInstanceOf(Actor::class, $actor);

        return $actor;
    }

    private static function scope(): SystemScope
    {
        $scope = self::getContainer()->get('vereinshafen.system_scope');
        self::assertInstanceOf(SystemScope::class, $scope);

        return $scope;
    }

    /** A main request as a page has it, without anybody logged in. */
    private static function pushRequest(): void
    {
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        $requests->push(Request::create('/'));
    }

    private static function logIn(TestPrincipal $principal): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($principal, AdminFixture::FIREWALL, $principal->getRoles()));
    }

    private static function keyOf(Actor $actor): ?string
    {
        return $actor->principal()?->key();
    }

    private static function raise(RuntimeException $exception): void
    {
        throw $exception;
    }
}
