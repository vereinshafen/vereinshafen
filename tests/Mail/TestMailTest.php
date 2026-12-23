<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailFrame;
use Vereinshafen\Core\Mail\MailFrameStore;
use Vereinshafen\Core\Mail\MailLimit;
use Vereinshafen\Core\Mail\MailLimitPeriod;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailTester;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the mail helpers of the base; no module runs. */
final class TestMailTest extends MembersTestCase
{
    protected static function modules(): array
    {
        return [];
    }

    #[Test]
    public function MAIL_15_PreviewIsTheFinishedMail(): void
    {
        $logo = (string) base64_decode(MailBuildTest::LOGO_PNG, true);
        $frames = self::service(MailFrameStore::class);
        $frames->saveLogo(self::upload('logo.png', $logo));
        $frames->save(new MailFrame('<p>Gespeicherter Kopf</p>', '<p>Gespeicherter Fuß</p>'));

        $preview = self::service(MailService::class)->preview(
            'Moin {{name}}',
            '<p>Hallo {{name}}, <strong>willkommen</strong>.</p>',
            new MailFrame('<p>Neuer Kopf</p>', '<p>Neuer Fuß</p>')
        );

        self::assertMatchesRegularExpression('#<html#i', $preview, 'The preview is not a whole mail.');
        $text = (new Crawler($preview))->filter('body')->text();
        self::assertMatchesRegularExpression('#Neuer Kopf.*Hallo (\{\{name\}\}|name), willkommen\..*Neuer Fuß#s', $text, 'The preview is not the content in the given frame with the names as values.');
        self::assertStringNotContainsString('Gespeichert', $text, 'The preview shows the saved frame.');
        self::assertStringContainsString('<strong>willkommen</strong>', $preview);
        self::assertSame(1, substr_count($preview, '<img'), 'The preview has not exactly one image.');
        self::assertStringContainsString('src="data:image/png;base64,' . base64_encode($logo) . '"', $preview, 'The preview does not show the saved logo.');
    }

    #[Test]
    public function MAIL_16_TestMailIsMarkedAndCounted(): void
    {
        self::saveMailSettings();
        self::service(MailSettingsStore::class)->saveLimit(new MailLimit(1, MailLimitPeriod::Day));
        self::service(MailFrameStore::class)->save(new MailFrame('<p>Gespeicherter Kopf</p>', '<p>Gespeicherter Fuß</p>'));
        $tester = self::service(MailTester::class);
        $unsaved = new MailFrame('<p>Neuer Kopf</p>', '<p>Neuer Fuß</p>');

        $outcome = $tester->send(new MailAddress('anna@example.org'), 'Moin', '<p>Probe</p>', [], $unsaved);
        self::assertSame('success', $outcome->type, $outcome->message);
        self::assertSame(['anna@example.org'], self::sentTo(), 'The test mail was not sent at once.');
        $mail = self::mailServer()->sent[0];
        self::assertInstanceOf(Email::class, $mail);
        foreach ([(string) $mail->getHtmlBody(), (string) $mail->getTextBody()] as $part) {
            self::assertStringContainsString('Neuer Kopf', $part, 'The test mail does not use the unsaved frame.');
            self::assertStringContainsString('Neuer Fuß', $part);
            self::assertStringNotContainsString('Gespeichert', $part, 'The test mail uses the saved frame.');
        }

        // The test mail took the one place of the limit.
        $refused = $tester->send(new MailAddress('bert@example.org'), 'Moin', '<p>Probe</p>', [], $unsaved);
        self::assertContains($refused->type, ['danger', 'warning'], 'The page would not say that the test mail was not sent.');
        self::service(MailService::class)->send(new MailAddress('cora@example.org'), 'Moin', 'Hallo');
        self::runCron();
        self::assertSame(['anna@example.org'], self::sentTo(), 'A mail went beyond the limit.');

        $list = $this->client->request('GET', '/system/mail');
        self::assertResponseStatusCodeSame(200);
        self::assertMatchesRegularExpression('/\bTest\b/', self::row($list, 'anna@example.org')->text(), 'The test mail is not marked.');
        self::assertDoesNotMatchRegularExpression('/\bTest\b/', self::row($list, 'cora@example.org')->text(), 'A mail that is no test is marked.');
    }

    private static function row(Crawler $page, string $recipient): Crawler
    {
        $rows = $page->filter('[data-list-row]')->reduce(
            static fn(Crawler $row): bool => str_contains($row->text(), $recipient)
        );
        self::assertCount(1, $rows, sprintf('The list does not show the mail to %s once.', $recipient));

        return $rows;
    }
}
