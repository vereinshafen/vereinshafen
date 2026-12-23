<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\Core\Tests\Support\MigrationVersions;
use Vereinshafen\MassMail\MailingState;

/**
 * Mass mails written before their text became formatted: the bodies are
 * plain text, and the migrations of the module after the attachments have
 * not run yet.
 */
final class MailingFormatMigrationTest extends MassMailTestCase
{
    /** The newest migration of the module before the text became formatted; those after it are the update. */
    private const string LAST_BEFORE = 'Version20261224000000';

    private const string TEXT = "Moin {{name}},\n\nam Sonnabend gibt es <Hafen> & Grill\nab 18 Uhr am Steg.\n\nBis dann!";

    #[Test]
    public function MAIL_14_MailingsKeepWording(): void
    {
        $draft = self::storeMailing('Sommerfest', self::TEXT, MailingState::Draft);
        $sent = self::storeMailing('Herbstfest', self::TEXT, MailingState::Done);
        $connection = self::connection();
        MigrationVersions::forgetAfter($connection, 'mass_mail', self::LAST_BEFORE);

        self::assertNotSame([], self::service(MigrationRunner::class)->migrate('mass_mail'), 'The update ran no migration.');

        foreach (['draft' => $draft, 'sent mailing' => $sent] as $what => $mailing) {
            $body = (string) $connection->fetchOne('SELECT body FROM mass_mail__mailing WHERE id = ?', [$mailing->getId()]);
            self::assertSame(self::TEXT, self::shownText($body), sprintf('The %s reads differently: %s', $what, $body));
        }
    }

    /** The text the HTML shows: a line break for each <br>, a blank line between paragraphs. */
    private static function shownText(string $html): string
    {
        $text = (string) preg_replace(['#<br\s*/?>\s*#i', '#</p>\s*#i'], ["\n", "\n\n"], $html);

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5));
    }
}
