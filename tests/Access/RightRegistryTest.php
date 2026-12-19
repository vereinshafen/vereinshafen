<?php

namespace Vereinshafen\Core\Tests\Access;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Access\RightProviderInterface;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

final class RightRegistryTest extends KernelTestCase
{
    #[Test]
    public function ROLE_02_CollectsRegisteredRights(): void
    {
        $first = new class implements RightProviderInterface {
            public function rights(): iterable
            {
                yield new Right('first.view', 'right.view');
                yield new Right('first.edit', 'right.edit', false);
            }
        };
        $second = new class implements RightProviderInterface {
            public function rights(): iterable
            {
                return [new Right('second.send', 'right.send')];
            }
        };

        $registry = new RightRegistry([$first, $second]);

        self::assertSame(
            [['first.view', 'right.view', true], ['first.edit', 'right.edit', false], ['second.send', 'right.send', true]],
            array_map(static fn (Right $right): array => [$right->key, $right->labelKey, $right->areaScoped], $registry->all()),
        );
        self::assertTrue($registry->has('second.send'));
        self::assertSame('first.edit', $registry->get('first.edit')?->key);
        self::assertFalse($registry->has('third.missing'));
        self::assertNull($registry->get('third.missing'));

        // The registry of the application collects the tagged providers, the test provider among them.
        $registered = self::getContainer()->get(RightRegistry::class);
        self::assertInstanceOf(RightRegistry::class, $registered);

        $read = $registered->get(TestRightProvider::READ);
        self::assertNotNull($read);
        self::assertSame(['right.read', true, 'test'], [$read->labelKey, $read->areaScoped, $read->domain()]);

        $manage = $registered->get(TestRightProvider::MANAGE);
        self::assertNotNull($manage);
        self::assertSame(['right.manage', false, 'test'], [$manage->labelKey, $manage->areaScoped, $manage->domain()]);

        $keys = array_map(static fn (Right $right): string => $right->key, $registered->all());
        self::assertContains(TestRightProvider::READ, $keys);
        self::assertContains(TestRightProvider::MANAGE, $keys);
    }
}
