<?php

namespace Vereinshafen\Members;

use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Mail\MailTemplateDefinition;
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
        $mail = dirname(__DIR__) . '/mail';

        return [
            new MailTemplateDefinition('members.email_confirm', 'mail.email_confirm', $mail . '/email_confirm.subject.txt', $mail . '/email_confirm.body.html', ['name', 'link', 'valid_until'], true),
            new MailTemplateDefinition('members.email_changed', 'mail.email_changed', $mail . '/email_changed.subject.txt', $mail . '/email_changed.body.html', ['name']),
            new MailTemplateDefinition('members.email_changed_by_other', 'mail.email_changed_by_other', $mail . '/email_changed_by_other.subject.txt', $mail . '/email_changed_by_other.body.html', ['name', 'email']),
            new MailTemplateDefinition('members.self_change', 'mail.self_change', $mail . '/self_change.subject.txt', $mail . '/self_change.body.html', ['name', 'fields', 'link']),
        ];
    }
}
