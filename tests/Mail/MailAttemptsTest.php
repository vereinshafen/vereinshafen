<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\UnclearDeliveryException;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the mail helpers of the base; no module runs. */
final class MailAttemptsTest extends MembersTestCase
{
    private const string UNREACHABLE = 'Connection could not be established';

    protected static function modules(): array
    {
        return [];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // One mail server for all requests and runs of a test.
        $this->client->disableReboot();
        self::saveMailSettings();
    }

    #[Test]
    public function MAIL_04_TriedThreeTimes(): void
    {
        $tries = 0;
        self::mailServer()->before = static function () use (&$tries): void {
            ++$tries;
        };
        self::mailServer()->failures['anna@example.org'] = new TransportException(self::UNREACHABLE);
        $id = self::send('anna@example.org');

        self::runCron();
        self::assertMail($id, MailState::Queued, 1, self::UNREACHABLE);
        self::advance(290);
        self::runCron();
        self::assertMail($id, MailState::Queued, 1, self::UNREACHABLE);
        self::advance(20);
        self::runCron();
        self::assertMail($id, MailState::Queued, 2, self::UNREACHABLE);
        self::advance(1790);
        self::runCron();
        self::assertMail($id, MailState::Queued, 2, self::UNREACHABLE);
        self::advance(20);
        self::runCron();
        self::assertMail($id, MailState::Failed, 3, self::UNREACHABLE);
        self::assertNothingWaits();
        self::assertSame(3, $tries);

        self::assertTrue(self::service(MailService::class)->retry($id));
        self::runCron();
        self::advance(310);
        self::runCron();
        self::assertMail($id, MailState::Queued, 2, self::UNREACHABLE);
        self::advance(1810);
        self::runCron();
        self::assertMail($id, MailState::Failed, 3, self::UNREACHABLE);
        self::assertNothingWaits();
        self::assertSame(6, $tries);
    }

    #[Test]
    public function MAIL_04_LaterAttemptSucceeds(): void
    {
        self::mailServer()->failures['anna@example.org'] = new TransportException(self::UNREACHABLE);
        $id = self::send('anna@example.org');
        self::runCron();
        self::assertMail($id, MailState::Queued, 1, self::UNREACHABLE);

        self::mailServer()->failures = [];
        self::advance(310);
        self::runCron();
        self::assertSame(MailState::Sent, self::stored(MailMessage::class, ['id' => $id])->getState());
        self::assertSame(['anna@example.org'], self::sentTo());
        self::assertNothingWaits();
    }

    #[Test]
    public function MAIL_04_UnclearIsNotSentAgain(): void
    {
        $reason = 'Connection closed unexpectedly';
        self::mailServer()->failures['anna@example.org'] = new UnclearDeliveryException($reason);
        self::mailServer()->refusals['bert@example.org'] = '550 Unbekannter Empfänger';
        $unclear = self::send('anna@example.org');
        self::send('bert@example.org');
        self::runCron();
        self::assertMail($unclear, MailState::Sending, 1, $reason);
        self::assertNothingWaits();
        self::assertCount(0, $this->failedMail('anna@example.org'), 'The mail is listed while it may still be on its way.');

        self::setMailState($unclear, MailState::Sending, '-11 minutes');
        $row = $this->failedMail('anna@example.org');
        self::assertCount(1, $row, 'The unclear mail is not listed.');
        self::assertStringContainsString('unklar', $row->text());
        self::assertStringContainsString($reason, $row->text());

        self::mailServer()->failures = [];
        self::mailServer()->refusals = [];
        self::assertSame(1, self::service(MailService::class)->retryFailed());
        self::runCron();
        self::assertSame(['bert@example.org'], self::sentTo());
        self::assertMail($unclear, MailState::Sending, 1, $reason);
    }

    /** @return iterable<string, array{string}> */
    public static function refusals(): iterable
    {
        yield 'the recipient' => ['550 Unbekannter Empfänger'];
        yield 'the login' => ['535 Anmeldung abgelehnt'];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function MAIL_08_RefusedIsFailedAtOnce(string $reply): void
    {
        self::mailServer()->refusals['anna@example.org'] = $reply;
        $id = self::send('anna@example.org');
        self::runCron();

        self::assertMail($id, MailState::Failed, 1, $reply);
        self::assertNothingWaits();
    }

    #[Test]
    public function MASS_07_CancelledMailNeverLeaves(): void
    {
        $service = self::service(MailService::class);
        $sent = self::send('anna@example.org');
        self::runCron();

        $queued = [self::send('bert@example.org'), self::send('cora@example.org')];
        $onItsWay = self::send('dora@example.org');
        self::assertSame(2, $service->cancel([$sent, ...$queued]));
        self::assertSame([$sent, $onItsWay], self::mailIds());

        $cancelled = null;
        self::mailServer()->before = static function (RawMessage $mail) use ($service, $onItsWay, &$cancelled): void {
            if ($mail instanceof Email && $mail->getTo()[0]->getAddress() === 'dora@example.org') {
                $cancelled = $service->cancel([$onItsWay]);
            }
        };
        self::mailServer()->failures['dora@example.org'] = new TransportException(self::UNREACHABLE);
        self::runCron();

        self::assertSame(0, $cancelled, 'A mail on its way counts as cancelled.');
        self::assertSame(MailState::Failed, self::stored(MailMessage::class, ['id' => $onItsWay])->getState());
        self::assertNothingWaits();
        self::assertSame(['anna@example.org'], self::sentTo());
    }

    private static function send(string $address): int
    {
        return self::service(MailService::class)->send(new MailAddress($address), 'Moin', 'Hallo');
    }

    private static function assertMail(int $id, MailState $state, int $attempts, string $reason): void
    {
        $mail = self::stored(MailMessage::class, ['id' => $id]);
        self::assertSame([$state, $attempts], [$mail->getState(), $mail->getAttempts()]);
        self::assertStringContainsString($reason, (string) $mail->getError());
    }

    /** No message is left that could send a mail, now or later. */
    private static function assertNothingWaits(): void
    {
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM core__messenger_messages'), 'Another attempt is queued.');
    }

    /** The row of the mail in the list of failed mails. */
    private function failedMail(string $recipient): Crawler
    {
        $page = $this->client->request('GET', '/system/mail/failed');
        self::assertResponseStatusCodeSame(200);

        return $page->filter('[data-list-row]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $recipient));
    }
}
