<?php

namespace Vereinshafen\Finance;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Module\ModuleInterface;

/** The manifest of the finance module. */
final class FinanceModule implements ModuleInterface
{
    public const string READ = 'finance.read';
    public const string BOOK = 'finance.book';
    public const string CLOSE = 'finance.close';
    public const string CONFIGURE = 'finance.configure';

    public function id(): string
    {
        return 'finance';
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
        return FinanceBundle::class;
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
            new Right(self::READ, 'right.read', true),
            new Right(self::BOOK, 'right.book', true),
            new Right(self::CONFIGURE, 'right.configure', false),
            new Right(self::CLOSE, 'right.close', false),
        ];
    }

    public function mailTemplates(): array
    {
        return [];
    }
}
