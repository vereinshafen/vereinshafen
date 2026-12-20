<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailTemplate;
use Vereinshafen\Core\Mail\MailTemplateNotFoundException;
use Vereinshafen\Core\Mail\MailTemplates;
use Vereinshafen\Core\Mail\UnknownPlaceholderException;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

final class MailTemplatesTest extends ModuleTestCase
{
    private const string KEY = 'alpha.greeting';

    #[Test]
    public function MAIL_02_EditedTemplateIsUsed(): void
    {
        self::install(on: ['alpha']);
        $templates = self::templates();

        $name = 'Anna & <b>{{name}}</b>';
        $original = ['Moin ' . $name, "Hallo $name,\n\nwillkommen an Bord, $name!"];
        self::assertSame($original, $templates->render(self::KEY, ['name' => $name]));

        $templates->edit(self::KEY, 'Ahoi {{name}}', 'Schön, dass du da bist, {{name}}.');
        self::assertTrue($templates->get(self::KEY)->edited);
        $edited = ['Ahoi Anna', 'Schön, dass du da bist, Anna.'];
        self::assertSame($edited, $templates->render(self::KEY, ['name' => 'Anna']));

        $refusal = null;
        try {
            $templates->edit(self::KEY, 'Servus {{nmae}}', '{{name}} von {{verein}} {{ Name }}');
        } catch (UnknownPlaceholderException $caught) {
            $refusal = $caught;
        }
        self::assertNotNull($refusal, 'A text with unknown placeholders was stored.');
        self::assertEqualsCanonicalizing(['nmae', 'verein', ' Name '], $refusal->names);
        self::assertSame($edited, $templates->render(self::KEY, ['name' => 'Anna']), 'The refused text is used.');

        $templates->reset(self::KEY);
        self::assertFalse($templates->get(self::KEY)->edited);
        self::assertSame($original, $templates->render(self::KEY, ['name' => $name]));
    }

    #[Test]
    public function MAIL_02_ModulesBringTemplates(): void
    {
        self::install(on: ['alpha']);
        self::assertContains(self::KEY, self::keys());
        self::templates()->edit(self::KEY, 'Ahoi {{name}}', 'Bis bald');

        self::install(on: [], off: ['alpha']);
        self::assertNotContains(self::KEY, self::keys());
        $missing = null;
        try {
            self::templates()->get(self::KEY);
        } catch (MailTemplateNotFoundException $caught) {
            $missing = $caught;
        }
        self::assertNotNull($missing, 'The template is there although the module is off.');

        self::install(on: ['alpha']);
        self::assertContains(self::KEY, self::keys());
        self::assertSame(['Ahoi Anna', 'Bis bald'], self::templates()->render(self::KEY, ['name' => 'Anna']));
    }

    /** @return list<string> */
    private static function keys(): array
    {
        return array_map(static fn(MailTemplate $template): string => $template->key, self::templates()->all());
    }

    private static function templates(): MailTemplates
    {
        $templates = self::getContainer()->get(MailTemplates::class);
        self::assertInstanceOf(MailTemplates::class, $templates);

        return $templates;
    }
}
