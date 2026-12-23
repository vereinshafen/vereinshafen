<?php

namespace Vereinshafen\Core\Tests\Schema;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailHtml;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\MigrationVersions;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/**
 * An installation from before formatted mails: an edited mail template holds
 * plain text, and the core migrations of the phase that turns it into HTML
 * have not run yet.
 */
#[SkipDatabaseRollback]
final class MailFormatMigrationTest extends ModuleTestCase
{
    /** The newest core migration before formatted mails; those after it are the update. */
    private const string LAST_BEFORE = 'Version20261223000000';

    private const string SUBJECT = 'Testmail von {{club_name}} & Co';

    private const string BODY = "Moin aus {{club_name}},\n\ndas ist <wichtig> & gut.\nZweite Zeile\n\nDein Vorstand";

    #[Test]
    public function MAIL_14_EditedTemplatesKeepWording(): void
    {
        self::bootKernel(['withoutModules' => true]);
        $connection = self::connection();
        MigrationVersions::forgetAfter(self::connection(), 'core', self::LAST_BEFORE);
        $connection->insert('core__mail_template', [$connection->quoteSingleIdentifier('key') => 'core.test', 'subject' => self::SUBJECT, 'body' => self::BODY]);

        self::assertNotSame([], self::runner()->migrate('core'), 'The update ran no migration.');
        $migrated = self::template();
        self::assertSame(self::SUBJECT, $migrated['subject'], 'The subject changed.');
        $body = $migrated['body'];
        self::assertMatchesRegularExpression('#^<p>Moin aus \{\{club_name\}\},</p>\s*<p>das ist #', $body, 'The blank line does not separate paragraphs.');
        self::assertStringContainsString('das ist &lt;wichtig&gt; &amp; gut.', $body, 'The text is read as HTML.');
        self::assertMatchesRegularExpression('#gut\.<br\s*/?>\s*Zweite Zeile</p>\s*<p>Dein Vorstand</p>$#', $body, 'A line break is lost.');

        $text = self::service(MailHtml::class)->toText($body);
        foreach (['Moin aus {{club_name}},', 'das ist <wichtig> & gut.', 'Zweite Zeile', 'Dein Vorstand'] as $wording) {
            self::assertStringContainsString($wording, $text, 'The wording changed.');
        }

        self::runner()->migrate('core');
        self::assertSame($migrated, self::template(), 'A second run changed the template again.');
    }

    /** @return array{subject: string, body: string} */
    private static function template(): array
    {
        $row = self::connection()->fetchAssociative('SELECT subject, body FROM core__mail_template');
        self::assertIsArray($row);

        return ['subject' => (string) $row['subject'], 'body' => (string) $row['body']];
    }

    private static function runner(): MigrationRunner
    {
        return self::service(MigrationRunner::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
