<?php

namespace Vereinshafen\Core\Tests\Members;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;
use Vereinshafen\Members\MembersModule;

/** Creating, changing and deleting a member needs members.write. */
final class MemberRightsTest extends MembersTestCase
{
    /** @return iterable<string, array{string, Closure(ContainerInterface): void, bool}> the method, who acts, whether it is served */
    public static function callers(): iterable
    {
        $reader = static function (ContainerInterface $container): void {
            ActsAs::account($container, 'leser', [MembersModule::READ]);
        };
        $writer = static function (ContainerInterface $container): void {
            ActsAs::account($container, 'schreiber', [MembersModule::WRITE]);
        };
        $nobody = static function (ContainerInterface $container): void {
            ActsAs::nobody($container);
        };

        foreach (['create', 'update', 'delete'] as $method) {
            yield $method . ' by an account holding only members.read' => [$method, $reader, false];
            yield $method . ' by an account holding members.write' => [$method, $writer, true];
        }
        yield 'create by nobody' => ['create', $nobody, false];
    }

    /** @param Closure(ContainerInterface): void $actAs */
    #[Test]
    #[DataProvider('callers')]
    public function SEC_25_Rights(string $method, Closure $actAs, bool $served): void
    {
        $container = self::getContainer();
        $svea = self::input('Svea', 'Ankerberg');
        $svea->periods = [self::period('2019-03-01')];
        self::storeMember($svea);
        $member = self::stored(Member::class, ['firstName' => 'Svea']);
        $before = self::membersState();
        $service = self::service(MemberService::class);
        $actAs($container);

        $refused = false;
        try {
            if ($method === 'create') {
                $service->create(self::input('Piet', 'Brandt'));
            } elseif ($method === 'update') {
                $service->update($member, self::renamed($member));
            } else {
                $service->delete($member);
            }
        } catch (AccessDeniedException) {
            $refused = true;
        }

        if ($served) {
            self::assertFalse($refused, 'The call was refused.');
            self::assertNotSame($before, self::membersState(), 'The served call changed nothing.');

            return;
        }
        self::assertTrue($refused, 'The call was served.');
        self::assertSame($before, self::membersState(), 'The refused call changed something.');
    }

    private static function renamed(Member $member): MemberInput
    {
        $input = MemberInput::of($member);
        $input->nickname = 'Ankerchen';

        return $input;
    }
}
