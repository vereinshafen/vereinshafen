<?php

namespace Vereinshafen\Members;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Module\ModuleInterface;

/** The manifest of the members module. */
final class MembersModule implements ModuleInterface
{
    public const string READ = 'members.read';
    public const string WRITE = 'members.write';

    public function id(): string
    {
        return 'members';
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
        return MembersBundle::class;
    }

    public function requires(): array
    {
        return [];
    }

    public function optional(): array
    {
        return [];
    }

    public function rights(): array
    {
        return [
            new Right(self::READ, 'right.read', false),
            new Right(self::WRITE, 'right.write', false),
        ];
    }

    public function mailTemplates(): array
    {
        return [];
    }
}
