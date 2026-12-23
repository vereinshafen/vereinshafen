<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Mail\MailFrame;
use Vereinshafen\Core\Mail\MailFrameStore;
use Vereinshafen\Core\Mail\MailTemplates;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the helpers of the base; the fixture module "alpha" brings the template. */
final class MailPreviewPagesTest extends MembersTestCase
{
    protected static function modules(): array
    {
        return ['alpha'];
    }

    /** @return iterable<string, array{string, string, string, string}> page, label of the field, text typed in, its words in the preview */
    public static function pages(): iterable
    {
        yield 'template page' => ['/system/mail/templates/alpha.greeting', 'body', '<p>Neuer <strong>Entwurf</strong> für {{name}}</p>', 'Neuer Entwurf für'];
        yield 'frame page' => [MailFramePageTest::PAGE, 'Kopf', '<p>Neuer <strong>Kopf</strong></p>', 'Neuer Kopf'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function MAIL_15_PagesShowPreview(string $path, string $field, string $typed, string $shown): void
    {
        self::service(MailFrameStore::class)->save(new MailFrame('<p>Gespeicherter Kopf</p>', '<p>Gespeicherter Fuß</p>'));
        $before = self::storedTexts();

        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        $name = $field === 'body' ? 'body' : MailFramePageTest::fieldName($page, $field);
        $answer = $this->client->submit($page->selectButton('Vorschau aktualisieren')->form(), [$name => $typed]);
        self::assertResponseStatusCodeSame(200);

        $preview = $answer->filter('iframe[sandbox]');
        self::assertCount(1, $preview, 'The page has not exactly one sandboxed preview.');
        $html = (string) $preview->attr('srcdoc');
        self::assertStringContainsString('<strong>', $html, 'The preview does not show the formatting.');
        self::assertStringContainsString($shown, (new Crawler($html))->filter('body')->text(), 'The preview does not show what stands in the form.');
        self::assertSame($before, self::storedTexts(), 'The preview saved the form.');
    }

    /** @return list<string> the stored subject and body of the template "alpha.greeting", head and foot of the frame */
    public static function storedTexts(): array
    {
        $template = self::service(MailTemplates::class)->get('alpha.greeting');
        $frame = self::service(MailFrameStore::class)->frame();

        return [$template->subject, $template->body, $frame->head, $frame->foot];
    }
}
