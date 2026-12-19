<?php

namespace Vereinshafen\Core\Tests\Support;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Access\RightProviderInterface;

/**
 * The rights of the tests, registered only in the test environment: an
 * area-scoped one and one that is not; their labels are in the domain "test".
 */
final class TestRightProvider implements RightProviderInterface
{
    public const string READ = 'test.read';
    public const string MANAGE = 'test.manage';

    public function rights(): iterable
    {
        yield new Right(self::READ, 'right.read', true);
        yield new Right(self::MANAGE, 'right.manage', false);
    }
}
