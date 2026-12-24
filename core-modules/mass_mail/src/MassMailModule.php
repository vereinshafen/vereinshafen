<?php

namespace Vereinshafen\MassMail;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Module\ModuleInterface;

/** The manifest of the mass mail module. */
final class MassMailModule implements ModuleInterface
{
    public const string SEND = 'mass_mail.send';
    public const string CONFIGURE = 'mass_mail.configure';

    public function id(): string
    {
        return 'mass_mail';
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
        return MassMailBundle::class;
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
        return [new Right(self::SEND, 'right.send', false), new Right(self::CONFIGURE, 'right.configure', false)];
    }

    public function mailTemplates(): array
    {
        return [];
    }
}
