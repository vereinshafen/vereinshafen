<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailFrame;
use Vereinshafen\Core\Mail\MailFrameStore;
use Vereinshafen\Core\Mail\MailTemplates;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\MassMail\MailingService;
use Vereinshafen\MassMail\RecipientSelection;

/** Saves through the services the pages use; "alpha" brings a template, "mass_mail" the drafts. */
final class MailHtmlSavingTest extends MembersTestCase
{
    private const string DIRTY = '<p>Moin <strong>Anna</strong></p><script>alert(1)</script><p><a href="javascript:alert(2)">Klick</a></p>';

    protected static function modules(): array
    {
        return ['members', 'mass_mail', 'alpha'];
    }

    /** @return iterable<string, array{string}> */
    public static function texts(): iterable
    {
        yield 'mail template' => ['template'];
        yield 'frame head' => ['frame'];
        yield 'mass mail draft' => ['draft'];
    }

    #[Test]
    #[DataProvider('texts')]
    public function MAIL_13_CleanedWhenSaved(string $text): void
    {
        $stored = match ($text) {
            'template' => self::savedTemplate(),
            'frame' => self::savedFrameHead(),
            'draft' => self::savedDraft(),
            default => self::fail('Unknown case ' . $text),
        };

        self::assertStringContainsString('<strong>Anna</strong>', $stored, 'The allowed formatting was lost.');
        self::assertStringContainsString('Klick', $stored);
        foreach (['<script', 'javascript', 'alert'] as $unsafe) {
            self::assertStringNotContainsString($unsafe, $stored, sprintf('"%s" was stored.', $unsafe));
        }
    }

    private static function savedTemplate(): string
    {
        $templates = self::service(MailTemplates::class);
        $templates->edit('alpha.greeting', 'Moin {{name}}', self::DIRTY);

        return $templates->get('alpha.greeting')->body;
    }

    private static function savedFrameHead(): string
    {
        $frames = self::service(MailFrameStore::class);
        $frames->save(new MailFrame(self::DIRTY, '<p>Fuß</p>'));

        return $frames->frame()->head;
    }

    private static function savedDraft(): string
    {
        $id = self::service(MailingService::class)->saveDraft(null, 'Sommerfest', self::DIRTY, new RecipientSelection(true), AdminFixture::EMAIL);

        return (string) self::connection()->fetchOne('SELECT body FROM mass_mail__mailing WHERE id = ?', [$id]);
    }
}
