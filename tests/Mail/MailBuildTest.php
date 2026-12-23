<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailFrame;
use Vereinshafen\Core\Mail\MailFrameStore;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the mail helpers of the base; modules run only where a test installs them. */
final class MailBuildTest extends MembersTestCase
{
    /** A PNG image of one pixel. */
    public const string LOGO_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected static function modules(): array
    {
        return [];
    }

    #[Test]
    public function MAIL_11_HtmlMailWithTextPart(): void
    {
        self::saveMailSettings();
        self::service(MailService::class)->sendHtml(
            new MailAddress('anna@example.org'),
            'Moin',
            '<p>Hallo <strong>Anna</strong>, hier ist der <a href="https://example.org/toern_2027">Törnplan</a>.</p>'
        );
        self::runCron();

        $mail = self::sentMail();
        self::assertStringContainsString('<strong>Anna</strong>', (string) $mail->getHtmlBody());
        self::assertStringContainsString('<a href="https://example.org/toern_2027">Törnplan</a>', (string) $mail->getHtmlBody());
        $text = (string) $mail->getTextBody();
        foreach (['Anna', 'Törnplan', 'https://example.org/toern_2027'] as $part) {
            self::assertStringContainsString($part, $text, sprintf('The text part lacks "%s".', $part));
        }
        self::assertStringNotContainsString('<strong>', $text, 'The text part holds HTML.');
    }

    #[Test]
    public function MAIL_11_PlainTextKeepsLineBreaks(): void
    {
        self::saveMailSettings();
        $body = "Hallo Anna,\n\nam Sonnabend <segeln> wir & grillen.\nBis dann";
        self::service(MailService::class)->send(new MailAddress('anna@example.org'), 'Moin', $body);
        self::runCron();

        $mail = self::sentMail();
        $html = (string) $mail->getHtmlBody();
        self::assertMatchesRegularExpression('#Hallo Anna,</p>\s*<p>am Sonnabend#', $html, 'The blank line does not separate paragraphs.');
        self::assertMatchesRegularExpression('#grillen\.<br\s*/?>\s*Bis dann#', $html, 'The line break is lost.');
        self::assertStringContainsString('&lt;segeln&gt; wir &amp; grillen', $html, 'The text is read as HTML.');
        self::assertStringContainsString($body, (string) $mail->getTextBody(), 'The text part is not the text handed over.');
    }

    /** @return iterable<string, array{list<string>, string, array<string, string>, string, string}> modules, template, values, pattern of the HTML part, part of the text part */
    public static function templates(): iterable
    {
        $link = 'https://verein.example.org/login/invitation/abc_DEF-123';
        yield 'core module, .html template' => [
            ['members', 'login'],
            'login.invitation',
            ['name' => 'Anna', 'link' => $link, 'valid_until' => '24.12.2026 18:00'],
            '#<a href="' . preg_quote($link, '#') . '">#',
            $link,
        ];
        yield 'fixture module, text template' => [
            ['alpha'],
            'alpha.greeting',
            ['name' => 'Anna'],
            '#Hallo Anna,</p>\s*<p>willkommen an Bord, Anna!#',
            "Hallo Anna,\n\nwillkommen an Bord, Anna!",
        ];
    }

    /**
     * @param list<string>          $modules
     * @param array<string, string> $values
     */
    #[Test]
    #[DataProvider('templates')]
    public function MAIL_11_TemplatesAreSentAsHtml(array $modules, string $key, array $values, string $html, string $text): void
    {
        self::install(on: $modules);
        foreach ($modules as $id) {
            self::service(MigrationRunner::class)->migrate($id);
        }
        self::saveMailSettings();

        self::service(MailService::class)->sendTemplate($key, new MailAddress('anna@example.org'), $values);
        self::runCron();

        $mail = self::sentMail();
        self::assertMatchesRegularExpression($html, (string) $mail->getHtmlBody());
        self::assertStringContainsString($text, (string) $mail->getTextBody());
    }

    #[Test]
    public function MAIL_11_QueuedBeforeUpdateIsSent(): void
    {
        self::saveMailSettings();
        $body = "Hallo Anna,\n\nbis <bald> & tschüss\nDein Vorstand";
        $id = self::service(MailService::class)->send(new MailAddress('anna@example.org'), 'Moin', $body);
        // As queued by the version before formatted mails.
        self::assertSame(1, self::connection()->update('core__mail_message', ['html' => null], ['id' => $id]));
        self::runCron();

        $mail = self::sentMail();
        $html = (string) $mail->getHtmlBody();
        self::assertMatchesRegularExpression('#Hallo Anna,</p>\s*<p>bis &lt;bald&gt; &amp; tschüss<br\s*/?>\s*Dein Vorstand#', $html);
        self::assertStringContainsString($body, (string) $mail->getTextBody());
    }

    #[Test]
    public function MAIL_12_FrameSurroundsMail(): void
    {
        self::saveMailSettings();
        $frames = self::service(MailFrameStore::class);
        $frames->saveLogo(self::upload('logo.png', (string) base64_decode(self::LOGO_PNG, true)));
        $frames->save(new MailFrame('<p>Segelverein Nordwind</p>', '<p>Hafenstraße 1, Kiel</p>'));

        self::service(MailService::class)->sendHtml(
            new MailAddress('anna@example.org'),
            'Moin',
            '<p>Inhalt der Mail</p><p><img src="https://example.org/bild.png" alt="Bild"></p>'
        );
        self::runCron();

        $mail = self::sentMail();
        $html = (string) $mail->getHtmlBody();
        self::assertSame(1, substr_count($html, '<img'), 'The logo is not the only image.');
        self::assertSame(1, preg_match('#<img[^>]*\ssrc="cid:([^"]+)"#', $html, $cid), 'The logo is not attached inline.');
        $inline = array_values(array_filter(
            $mail->getAttachments(),
            static fn(DataPart $part): bool => $part->getDisposition() === 'inline'
        ));
        self::assertCount(1, $inline, 'The mail has not exactly one inline part.');
        self::assertSame('image/png', $inline[0]->getContentType());
        self::assertSame(base64_decode(self::LOGO_PNG, true), $inline[0]->getBody());
        self::assertContains($cid[1] ?? null, [$inline[0]->getFilename(), $inline[0]->getContentId()], 'The image refers to another part.');
        self::assertInOrder(['Segelverein Nordwind', 'Inhalt der Mail', 'Hafenstraße 1, Kiel'], $html, 'HTML part');

        $text = (string) $mail->getTextBody();
        self::assertInOrder(['Segelverein Nordwind', 'Inhalt der Mail', 'Hafenstraße 1, Kiel'], $text, 'text part');
        foreach (['cid:', 'logo', '<img', '!['] as $logo) {
            self::assertStringNotContainsStringIgnoringCase($logo, $text, 'The text part holds the logo.');
        }
    }

    #[Test]
    public function MAIL_12_NameWithoutFrame(): void
    {
        self::saveMailSettings();
        self::service(Settings::class)->set('club.name', 'Segelverein Nordwind');

        self::service(MailService::class)->sendHtml(new MailAddress('anna@example.org'), 'Moin', '<p>Inhalt der Mail</p>');
        self::runCron();

        $html = (string) self::sentMail()->getHtmlBody();
        self::assertInOrder(['Segelverein Nordwind', 'Inhalt der Mail'], $html, 'HTML part');
        self::assertStringNotContainsString('<img', $html);
    }

    #[Test]
    public function MAIL_13_CleanedBeforeSending(): void
    {
        self::saveMailSettings();
        $id = self::service(MailService::class)->sendHtml(new MailAddress('anna@example.org'), 'Moin', '<p>Moin</p>');
        // As written into the outbox past the service.
        self::assertSame(1, self::connection()->update(
            'core__mail_message',
            ['html' => '<p>Moin</p><script>alert(1)</script><p><a href="javascript:alert(2)">Klick</a></p>'],
            ['id' => $id]
        ));
        self::runCron();

        $html = (string) self::sentMail()->getHtmlBody();
        self::assertStringContainsString('Klick', $html);
        foreach (['<script', 'javascript', 'alert'] as $unsafe) {
            self::assertStringNotContainsString($unsafe, $html, sprintf('"%s" was sent.', $unsafe));
        }
    }

    /** The one mail the server accepted. */
    private static function sentMail(): Email
    {
        $sent = self::mailServer()->sent;
        self::assertCount(1, $sent, 'The server did not accept exactly one mail.');
        self::assertInstanceOf(Email::class, $sent[0]);

        return $sent[0];
    }

    /** @param list<string> $parts */
    private static function assertInOrder(array $parts, string $haystack, string $what): void
    {
        $offset = 0;
        foreach ($parts as $part) {
            $position = strpos($haystack, $part, $offset);
            self::assertNotFalse($position, sprintf('The %s lacks "%s" after what comes before it: %s', $what, $part, $haystack));
            $offset = $position + strlen($part);
        }
    }
}
