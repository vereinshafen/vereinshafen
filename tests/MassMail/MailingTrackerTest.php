<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingTracker;
use Vereinshafen\MassMail\Recipient;
use Vereinshafen\MassMail\RecipientState;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberService;

final class MailingTrackerTest extends MassMailTestCase
{
    #[Test]
    public function MASS_04_StatesFollowTheMails(): void
    {
        self::saveMailSettings();
        $mailing = self::storeMailing();
        $anna = self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org'));
        $bert = self::storeRecipient($mailing, self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));
        self::storeRecipient($mailing, self::storeAddressee('Cora', 'Carstens'));
        $tracker = self::service(MailingTracker::class);
        $tracker->align();
        self::assertSame(MailingState::Sending, self::mailingState($mailing), 'The mailing is done while mails wait.');

        // The task of this run comes before the mails, so the states are those of the events.
        self::mailServer()->refusals['bert@example.org'] = '550 Unbekannter Empfänger';
        self::runCron();
        self::assertSame(RecipientState::Sent, self::recipientState($anna));
        self::assertSame(RecipientState::Failed, self::recipientState($bert));
        $tracker->align();
        self::assertSame(MailingState::Done, self::mailingState($mailing));

        self::assertTrue(self::service(MailService::class)->retry((int) $bert->getMailMessageId()));
        self::assertSame(RecipientState::Queued, self::recipientState($bert));
        $tracker->align();
        self::assertSame(MailingState::Done, self::mailingState($mailing), 'Sending one mail again opened the mailing again.');

        self::mailServer()->refusals = [];
        self::runCron();
        self::assertSame(RecipientState::Sent, self::recipientState($bert));
        self::assertSame(MailingState::Done, self::mailingState($mailing));
    }

    #[Test]
    public function MASS_04_MissedStatesAreCaughtUp(): void
    {
        $over = self::storeMailing('Sommerfest');
        $sent = self::storeRecipient($over, self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org'));
        $failed = self::storeRecipient($over, self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));
        $stuck = self::storeRecipient($over, self::storeAddressee('Cora', 'Carstens', 'cora@example.org'));
        $running = self::storeMailing('Winterlager');
        $onItsWay = self::storeRecipient($running, self::storeAddressee('Dora', 'Dorn', 'dora@example.org'));

        self::setMail($sent, MailState::Sent);
        self::setMail($failed, MailState::Failed);
        self::setMail($stuck, MailState::Sending, '-11 minutes');
        self::setMail($onItsWay, MailState::Sending, '-9 minutes');
        self::runCron();

        self::assertSame(RecipientState::Sent, self::recipientState($sent));
        self::assertSame(RecipientState::Failed, self::recipientState($failed));
        self::assertSame(RecipientState::Failed, self::recipientState($stuck));
        self::assertSame(MailingState::Done, self::mailingState($over));
        self::assertSame(RecipientState::Queued, self::recipientState($onItsWay));
        self::assertSame(MailingState::Sending, self::mailingState($running));
    }

    /** @return iterable<string, array{bool}> */
    public static function deletions(): iterable
    {
        yield 'at once' => [true];
        yield 'while the module was off' => [false];
    }

    #[Test]
    #[DataProvider('deletions')]
    public function MEM_07_DeletedMemberIsCleared(bool $moduleRuns): void
    {
        $mailing = self::storeMailing();
        $deleted = self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org'));
        $other = self::storeRecipient($mailing, self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));

        if (!$moduleRuns) {
            self::install(on: ['members'], off: ['mass_mail']);
        }
        self::service(MemberService::class)->delete(self::stored(Member::class, ['firstName' => 'Anna']));
        if (!$moduleRuns) {
            self::install(on: self::modules());
            self::runCron();
        }

        $cleared = self::stored(Recipient::class, ['id' => $deleted->getId()]);
        self::assertNull($cleared->getName());
        self::assertNull($cleared->getEmail());
        $kept = self::stored(Recipient::class, ['id' => $other->getId()]);
        self::assertSame('Bert Brandt', $kept->getName());
        self::assertSame('bert@example.org', $kept->getEmail());
    }
}
