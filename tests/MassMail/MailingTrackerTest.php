<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\ActsAs;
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

        self::assertTrue(self::service(MailService::class)->retry((int) self::mailMessageIdOf($bert)));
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
        self::assertSame(RecipientState::Unclear, self::recipientState($stuck));
        self::assertSame(MailingState::Done, self::mailingState($over));
        self::assertSame(RecipientState::Queued, self::recipientState($onItsWay));
        self::assertSame(MailingState::Sending, self::mailingState($running));

        // A later result of a mail of a finished mailing moves its end.
        $criteria = ['id' => $over->getId()];
        $earlier = '2020-01-01 00:00:00';
        self::connection()->update('mass_mail__mailing', ['finished_at' => $earlier], $criteria);
        self::assertTrue(self::service(MailService::class)->retry((int) self::mailMessageIdOf($failed)));
        self::setMail($failed, MailState::Sending, '-11 minutes');
        self::runCron();
        self::assertSame(RecipientState::Unclear, self::recipientState($failed));
        self::assertGreaterThan($earlier, (string) self::connection()->fetchOne('SELECT finished_at FROM mass_mail__mailing WHERE id = :id', $criteria));
    }

    #[Test]
    public function MASS_04_RecordOutlivesItsMails(): void
    {
        $mailing = self::storeMailing('Sommerfest', 'Wir treffen uns um neun Uhr am Steg.');
        $recipient = static fn(string $firstName, string $lastName): Recipient => self::storeRecipient($mailing, self::storeAddressee($firstName, $lastName, strtolower($firstName) . '@example.org'));
        self::setMail($recipient('Anna', 'Ankerberg'), MailState::Sent);
        self::setMail($recipient('Bert', 'Brandt'), MailState::Sent);
        self::setMail($recipient('Cora', 'Carstens'), MailState::Failed);
        self::setMail($recipient('Dora', 'Dahl'), MailState::Sending, '-11 minutes');
        self::storeRecipient($mailing, self::storeAddressee('Emil', 'Ewald'));
        self::service(MailingTracker::class)->align();

        self::service(MailService::class)->forget(self::mailIds());
        self::assertSame([], self::mailIds());
        self::runCron();

        self::assertSame(MailingState::Done, self::mailingState($mailing));
        $page = $this->client->request('GET', '/mass-mail/' . $mailing->getId())->filter('main');
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Sommerfest', $page->text());
        self::assertStringContainsString('Wir treffen uns um neun Uhr am Steg.', $page->text());
        foreach (['gesendet' => 2, 'fehlgeschlagen' => 1, 'unklar' => 1, 'keine Adresse' => 1] as $label => $count) {
            self::assertMatchesRegularExpression(sprintf('/\b%1$d\s*%2$s|%2$s:?\s*%1$d\b/', $count, $label), $page->text());
        }
        $rows = $page->filter('[data-recipient]');
        self::assertCount(5, $rows);
        foreach ([
            ['Anna Ankerberg', 'anna@example.org', 'sent'],
            ['Bert Brandt', 'bert@example.org', 'sent'],
            ['Cora Carstens', 'cora@example.org', 'failed'],
            ['Dora Dahl', 'dora@example.org', 'unclear'],
            ['Emil Ewald', '', 'no_address'],
        ] as [$name, $address, $state]) {
            $row = $rows->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $name));
            self::assertCount(1, $row, sprintf('The page does not show "%s" once.', $name));
            self::assertStringContainsString($address, $row->text());
            self::assertSame($state, $row->attr('data-state'), $name);
        }
    }

    #[Test]
    public function MEM_07_DeletedMemberIsCleared(): void
    {
        $mailing = self::storeMailing();
        $deleted = self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org'));
        $other = self::storeRecipient($mailing, self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));

        self::service(MemberService::class)->delete(self::stored(Member::class, ['firstName' => 'Anna']));

        $cleared = self::stored(Recipient::class, ['id' => $deleted->getId()]);
        self::assertNull($cleared->getName());
        self::assertNull($cleared->getEmail());
        $kept = self::stored(Recipient::class, ['id' => $other->getId()]);
        self::assertSame('Bert Brandt', $kept->getName());
        self::assertSame('bert@example.org', $kept->getEmail());
    }

    /** @return iterable<string, array{string, bool}> the method, whether the system calls it (else the administrator) */
    public static function catchingUp(): iterable
    {
        foreach (['align', 'clearDeleted'] as $method) {
            yield $method . ' by the administrator' => [$method, false];
            yield $method . ' by the system' => [$method, true];
        }
    }

    #[Test]
    #[DataProvider('catchingUp')]
    public function SEC_27_SystemOnly(string $method, bool $bySystem): void
    {
        $mailing = self::storeMailing();
        $sent = self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org'));
        $gone = self::storeRecipient($mailing, self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));
        self::setMail($sent, MailState::Sent);
        // The member is gone without the event that clears its recipients: both methods clear it.
        self::connection()->delete('members__member', ['first_name' => 'Bert']);
        $states = static function () use ($sent, $gone): array {
            $cleared = self::stored(Recipient::class, ['id' => $gone->getId()]);

            return [self::recipientState($sent), $cleared->getName(), $cleared->getEmail()];
        };
        $before = [RecipientState::Queued, 'Bert Brandt', 'bert@example.org'];
        self::assertSame($before, $states());
        $tracker = self::service(MailingTracker::class);
        if ($bySystem) {
            ActsAs::system(self::getContainer());
        } else {
            ActsAs::administrator(self::getContainer());
        }

        $refused = false;
        try {
            if ($method === 'align') {
                $tracker->align();
            } else {
                $tracker->clearDeleted();
            }
        } catch (AccessDeniedException) {
            $refused = true;
        }

        if ($bySystem) {
            self::assertFalse($refused, 'The call was refused.');
            self::assertNotSame($before, $states(), 'The served call changed nothing.');

            return;
        }
        self::assertTrue($refused, 'The call was served.');
        self::assertSame($before, $states(), 'The refused call changed the recipients.');
    }
}
