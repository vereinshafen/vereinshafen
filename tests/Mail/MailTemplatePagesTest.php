<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailTemplates;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

final class MailTemplatePagesTest extends ModuleTestCase
{
    private const string KEY = 'alpha.greeting';
    private const string PAGE = '/system/mail/templates/' . self::KEY;

    #[Test]
    public function MAIL_02_EditsATemplate(): void
    {
        self::install(on: ['alpha']);
        $client = self::createClient();
        AdminFixture::logIn($client);

        $list = $client->request('GET', '/system/mail/templates');
        self::assertResponseStatusCodeSame(200);
        $page = $client->click($list->selectLink('Begrüßung')->link());
        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::PAGE, $client->getRequest()->getPathInfo());

        $form = $page->selectButton('Speichern')->form();
        self::assertSame('Moin {{name}}', $form->getValues()['subject']);
        $client->submit($form, ['subject' => 'Ahoi {{name}}', 'body' => 'Bis bald, {{name}}.']);
        self::assertResponseRedirects();
        self::assertSame(['Ahoi {{name}}', 'Bis bald, {{name}}.'], self::texts());

        $page = $client->request('GET', self::PAGE);
        $answer = $client->submit($page->selectButton('Speichern')->form(), ['subject' => 'Servus {{name}}', 'body' => 'Hallo {{nmae}}']);
        self::assertResponseStatusCodeSame(422);
        $body = $answer->filter('[name="body"]');
        self::assertCount(1, $body, 'The form is not shown again.');
        self::assertStringContainsString('is-invalid', (string) $body->attr('class'), 'The field body carries no error.');
        self::assertStringContainsString('nmae', $answer->filter('.invalid-feedback')->text(), 'The error does not name the placeholder.');
        self::assertStringNotContainsString('is-invalid', (string) $answer->filter('[name="subject"]')->attr('class'));
        self::assertSame(['Ahoi {{name}}', 'Bis bald, {{name}}.'], self::texts(), 'The refused text was stored.');
    }

    /** @return array{string, string} the stored subject and body */
    private static function texts(): array
    {
        $templates = self::getContainer()->get(MailTemplates::class);
        self::assertInstanceOf(MailTemplates::class, $templates);
        $template = $templates->get(self::KEY);

        return [$template->subject, $template->body];
    }
}
