<?php

namespace Vereinshafen\Login;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Module\ModuleInterface;

/** The manifest of the login module. */
final class LoginModule implements ModuleInterface
{
    public const string LOGIN = 'login.login';

    public function id(): string
    {
        return 'login';
    }

    public function name(): string
    {
        return 'module.name';
    }

    public function description(): string
    {
        return 'module.description';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function bundle(): string
    {
        return LoginBundle::class;
    }

    public function requires(): array
    {
        return ['members'];
    }

    public function optional(): array
    {
        return [];
    }

    public function rights(): array
    {
        return [new Right(self::LOGIN, 'right.login', false)];
    }

    public function mailTemplates(): array
    {
        return [];
    }
}
