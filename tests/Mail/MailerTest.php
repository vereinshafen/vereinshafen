<?php

namespace Vereinshafen\Tests\Mail;

use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;
use Vereinshafen\Mail\Mailer;
use Vereinshafen\Mail\Model\MailResult;
use Vereinshafen\Module\PendingMigrationRunner;
use Vereinshafen\Settings\Settings;
use Vereinshafen\Tests\ModulesDirectory;

final class MailerTest extends KernelTestCase
{
    use Mailpit;
    use ModulesDirectory;

    private const string SUBJECT = 'Einladung zur Mitgliederversammlung';

    private const string TEXT = "Hallo,\nam Freitag um 19 Uhr ist Mitgliederversammlung im Bootshaus.";

    private const array MAILPIT = [
        'app.mail.host' => 'mailpit',
        'app.mail.port' => '1025',
        'app.mail.username' => 'vorstand-login',
        'app.mail.password' => 'vorstand-passwort',
        'app.mail.sender' => 'vorstand@example.org',
        'app.mail.verify_certificate' => '0'
    ];

    private TestHandler $log;

    protected function setUp(): void
    {
        self::bootKernel();
        self::getContainer()->get(PendingMigrationRunner::class)->run();
        self::connection()->createQueryBuilder()->delete('setting')->executeStatement();
        $this->log = new TestHandler();
    }

    public function testMAIL_03_HandedToServerOfSettings(): void
    {
        self::storeSettings(self::MAILPIT);
        self::clearMailpit();

        $result = $this->mailer()->send('mitglied@example.org', self::SUBJECT, self::TEXT);

        self::assertResult(true, 'mail.sent', 'mitglied@example.org', $result);
        $mails = self::mailsTo('mitglied@example.org');
        self::assertCount(1, $mails);
        self::assertSame('vorstand@example.org', $mails[0]['From']['Address']);
        self::assertSame(['mitglied@example.org'], array_column($mails[0]['To'], 'Address'));
        self::assertSame(self::SUBJECT, $mails[0]['Subject']);
        self::assertSame(self::TEXT, rtrim(str_replace("\r\n", "\n", $mails[0]['Text'])));
        self::assertSame('vorstand-login', $mails[0]['Username']);
    }

    public function testMAIL_03_GivenUpAfterTimeLimitAndNotRepeated(): void
    {
        // A server that takes connections into its queue but never accepts or answers them.
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($server);
        $address = (string) stream_socket_get_name($server, false);
        self::storeSettings([
            'app.mail.host' => '127.0.0.1',
            'app.mail.port' => substr($address, strrpos($address, ':') + 1),
            'app.mail.sender' => 'vorstand@example.org'
        ]);

        $start = microtime(true);
        $result = $this->mailer()->send('mitglied@example.org', self::SUBJECT, self::TEXT);
        $seconds = microtime(true) - $start;

        self::assertFalse($result->sent);
        self::assertGreaterThanOrEqual(9.0, $seconds);
        self::assertLessThanOrEqual(15.0, $seconds);
        $connections = 0;
        while (@stream_socket_accept($server, 0) !== false) {
            ++$connections;
        }
        self::assertSame(1, $connections);
    }

    public function testMAIL_03_StoredNowhereAndNotLogged(): void
    {
        self::storeSettings(self::MAILPIT);
        self::clearMailpit();
        $rowsBefore = self::rowsPerTable();

        $result = $this->mailer()->send('mitglied@example.org', self::SUBJECT, self::TEXT);

        self::assertTrue($result->sent);
        self::assertSame([], $this->log->getRecords());
        self::assertSame($rowsBefore, self::rowsPerTable());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function failures(): iterable
    {
        yield 'nothing stored' => [[], 'incomplete'];
        yield 'refused port' => [
            ['app.mail.host' => '127.0.0.1', 'app.mail.port' => '1', 'app.mail.sender' => 'vorstand@example.org'],
            'Connection refused'
        ];
        yield 'unknown host' => [
            [
                'app.mail.host' => 'mail.example.invalid',
                'app.mail.port' => '587',
                'app.mail.sender' => 'vorstand@example.org'
            ],
            'getaddrinfo'
        ];
    }

    /**
     * @param array<string, string> $settings
     */
    #[DataProvider('failures')]
    public function testMAIL_04_FailedWithSentenceAndReasonInLog(array $settings, string $reason): void
    {
        self::storeSettings($settings);

        $result = $this->mailer()->send('mitglied@example.org', self::SUBJECT, self::TEXT);

        self::assertResult(false, 'mail.failed', 'mitglied@example.org', $result);
        $this->assertOneErrorWithReason($reason);
    }

    public function testMAIL_04_ServerWithoutAddressesWithUmlauts(): void
    {
        $server = new Process(['php', __DIR__ . '/smtp-without-umlauts.php'], timeout: 30);
        $server->start();
        $server->waitUntil(static fn (string $type, string $output): bool => str_contains($output, "\n"));
        self::storeSettings([
            'app.mail.host' => '127.0.0.1',
            'app.mail.port' => trim($server->getOutput()),
            'app.mail.sender' => 'vorstand@example.org',
            'app.mail.verify_certificate' => '0'
        ]);

        $result = $this->mailer()->send('müller@example.org', self::SUBJECT, self::TEXT);

        self::assertResult(false, 'mail.failed', 'müller@example.org', $result);
        $this->assertOneErrorWithReason('non-ASCII characters');
    }

    public function testMAIL_02_CertificateCheckedByDefault(): void
    {
        $settings = self::MAILPIT;
        unset($settings['app.mail.verify_certificate']);
        self::storeSettings($settings);
        self::clearMailpit();

        $result = $this->mailer()->send('mitglied@example.org', self::SUBJECT, self::TEXT);

        self::assertFalse($result->sent);
        $this->assertOneErrorWithReason('certificate verify failed');
        self::assertSame([], self::mailsTo('mitglied@example.org'));
    }

    public function testMAIL_02_ServerWithoutTlsRefused(): void
    {
        self::storeSettings(['app.mail.host' => 'mailpit-plain'] + self::MAILPIT);
        self::clearMailpit('mailpit-plain');

        $result = $this->mailer()->send('mitglied@example.org', self::SUBJECT, self::TEXT);

        self::assertFalse($result->sent);
        $this->assertOneErrorWithReason('TLS required');
        self::assertSame([], self::mailsTo('mitglied@example.org', 'mailpit-plain'));
    }

    private function mailer(): Mailer
    {
        $logger = new Logger('test', [$this->log], [new PsrLogMessageProcessor()]);

        return new Mailer(self::getContainer()->get(Settings::class), $logger);
    }

    private static function assertResult(bool $sent, string $sentence, string $to, MailResult $result): void
    {
        self::assertSame($sent, $result->sent);
        self::assertSame($sentence, $result->message->getMessage());
        self::assertSame(['%to%' => $to], $result->message->getParameters());
    }

    /**
     * One error in the log that names the reason and holds neither subject nor text of the mail.
     */
    private function assertOneErrorWithReason(string $reason): void
    {
        $records = $this->log->getRecords();
        self::assertCount(1, $records);
        self::assertSame(Level::Error, $records[0]->level);
        self::assertStringContainsStringIgnoringCase($reason, $records[0]->message);
        $logged = $records[0]->message . json_encode($records[0]->context);
        self::assertStringNotContainsString(self::SUBJECT, $logged);
        self::assertStringNotContainsString('Mitgliederversammlung im Bootshaus', $logged);
    }

    /**
     * @param array<string, string> $values
     */
    private static function storeSettings(array $values): void
    {
        $settings = self::getContainer()->get(Settings::class);
        foreach ($values as $name => $value) {
            $settings->set($name, $value);
        }
    }

    /**
     * @return array<string, int>
     */
    private static function rowsPerTable(): array
    {
        $connection = self::connection();
        $platform = $connection->getDatabasePlatform();
        $rows = [];
        foreach ($connection->createSchemaManager()->introspectTableNames() as $tableName) {
            $table = $tableName->toSQL($platform);
            $rows[$table] = (int) $connection->createQueryBuilder()->select('COUNT(*)')->from($table)->fetchOne();
        }

        return $rows;
    }

    private static function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
