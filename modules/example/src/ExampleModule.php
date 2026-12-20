<?php

namespace Vereinshafen\Example;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Mail\MailTemplateDefinition;
use Vereinshafen\Core\Module\ModuleInterface;

/** The manifest of the example module. */
final class ExampleModule implements ModuleInterface
{
    public const string USE = 'example.use';

    public function id(): string
    {
        return 'example';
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
        return ExampleBundle::class;
    }

    public function requires(): array
    {
        return [];
    }

    public function optional(): array
    {
        return ['members'];
    }

    public function rights(): array
    {
        return [new Right(self::USE, 'right.use', false)];
    }

    public function mailTemplates(): array
    {
        $mail = dirname(__DIR__) . '/mail';

        return [new MailTemplateDefinition('example.notes', 'mail.name', $mail . '/notes.subject.txt', $mail . '/notes.body.txt', ['count', 'notes'])];
    }
}
