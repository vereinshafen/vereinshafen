<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Throwable;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\MailingService;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\Recipient;
use Vereinshafen\MassMail\RecipientSelection;
use Vereinshafen\MassMail\RecipientState;
use Vereinshafen\MassMail\SendResult;

final class MailingServiceTest extends MassMailTestCase
{
    #[Test]
    public function MASS_02_EachRecipientOnce(): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org', 'Anni');
        self::storeAddressee('Bert', 'Ankerberg', 'bert@example.org');
        self::storeAddressee('Cora', 'Carstens');
        $id = self::saveDraft();

        self::assertSame(SendResult::Sent, self::service(MailingService::class)->send($id));

        self::assertSame(MailingState::Sending, self::stored(Mailing::class, ['id' => $id])->getState());
        foreach ([['Anna Ankerberg', 'anna@example.org', 'Moin Anni'], ['Bert Ankerberg', 'bert@example.org', 'Moin Bert']] as [$name, $address, $subject]) {
            $recipient = self::stored(Recipient::class, ['name' => $name]);
            self::assertSame($address, $recipient->getEmail());
            self::assertSame(RecipientState::Queued, $recipient->getState());
            $mail = self::stored(MailMessage::class, ['id' => $recipient->getMailMessageId()]);
            self::assertStringContainsString($address, $mail->getRecipient());
            self::assertSame($subject, $mail->getSubject());
            self::assertSame('Hallo ' . $name, $mail->getBody());
            self::assertSame('mass_mail:' . $recipient->getId(), $mail->getReference());
        }
        $unreachable = self::stored(Recipient::class, ['name' => 'Cora Carstens']);
        self::assertSame(RecipientState::NoAddress, $unreachable->getState());
        self::assertNull($unreachable->getMailMessageId());
        self::assertStoredRows(recipients: 3, mails: 2);

        self::assertSame(SendResult::NotADraft, self::service(MailingService::class)->send($id));
        self::assertStoredRows(recipients: 3, mails: 2);
    }

    #[Test]
    public function MASS_02_InterruptedSendLeavesNothing(): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        self::storeAddressee('Bert', 'Brandt', 'bert@example.org');
        $id = self::saveDraft();

        $mails = 0;
        self::service(EventDispatcherInterface::class)->addListener(SendMessageToTransportsEvent::class, static function () use (&$mails): void {
            if (++$mails === 2) {
                throw new RuntimeException('The second mail is interrupted.');
            }
        });
        try {
            self::service(MailingService::class)->send($id);
            self::fail('The send was not interrupted.');
        } catch (Throwable $exception) {
            self::assertSame('The second mail is interrupted.', $exception->getMessage());
        }

        // As in the next request, without the listener.
        self::ensureKernelShutdown();
        self::assertSame(MailingState::Draft, self::stored(Mailing::class, ['id' => $id])->getState());
        self::assertStoredRows(recipients: 0, mails: 0);

        self::assertSame(SendResult::Sent, self::service(MailingService::class)->send($id));
        self::assertStoredRows(recipients: 2, mails: 2);
    }

    #[Test]
    public function MASS_01_SavingTheSameDraftTwiceKeepsOne(): void
    {
        $id = self::saveDraft();

        self::assertSame($id, self::service(MailingService::class)->saveDraft($id, 'Moin {{nickname}}', 'Hallo {{name}}', new RecipientSelection(true), AdminFixture::USERNAME));
        self::assertSame(1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM mass_mail__mailing'));
    }

    private static function saveDraft(): int
    {
        return self::service(MailingService::class)->saveDraft(null, 'Moin {{nickname}}', 'Hallo {{name}}', new RecipientSelection(true), AdminFixture::USERNAME);
    }

    /** Each mail in the outbox has its message in the queue. */
    private static function assertStoredRows(int $recipients, int $mails): void
    {
        $rows = [];
        foreach (['mass_mail__recipient', 'core__mail_message', 'core__messenger_messages'] as $table) {
            $rows[$table] = (int) self::connection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
        }
        self::assertSame(['mass_mail__recipient' => $recipients, 'core__mail_message' => $mails, 'core__messenger_messages' => $mails], $rows);
    }
}
