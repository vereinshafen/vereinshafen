<?php

namespace Vereinshafen\Fixture\Careless;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Tests\Support\FixtureModule;

/**
 * A module that forgets what the core must make up for (SEC-05 to SEC-10): pages
 * and a Live Component without a right, a public page the walk is not told of,
 * a page that names only the login right, a settings card that checks no token,
 * a download that takes the number of any stored file from the request and a
 * page of a right that knows areas showing a record of any area.
 */
final class CarelessModule extends FixtureModule
{
    public const string USE = 'careless.use';

    public function id(): string
    {
        return 'careless';
    }

    public function bundle(): string
    {
        return CarelessBundle::class;
    }

    public function rights(): array
    {
        return [new Right(self::USE, 'right.use', false)];
    }
}
