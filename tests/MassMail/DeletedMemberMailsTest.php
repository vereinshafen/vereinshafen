<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\Recipient;
use Vereinshafen\MassMail\RecipientState;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberService;

final class DeletedMemberMailsTest extends MassMailTestCase
{
    /** @return iterable<string, array{bool}> */
    public static function deletions(): iterable
    {
        yield 'at once' => [true];
        yield 'while the module was off' => [false];
    }

    #[Test]
    #[DataProvider('deletions')]
    public function MEM_07_MailsToDeletedMemberAreRemoved(bool $moduleRuns): void
    {
        self::saveMailSettings();
        $anna = self::storeAddressee('Anna', 'Ankerberg', 'frueher@example.org');
        self::storeRecipient(self::storeMailing('Sommerfest'), $anna);
        self::runCron();
        self::assertSame(['frueher@example.org'], self::sentTo());

        $earlier = self::storeMailing('Winterlager');
        $waitingEarlier = self::storeRecipient($earlier, $anna);
        self::connection()->update('members__member', ['email' => 'anna@example.org'], ['id' => $anna->getId()]);
        $current = self::storeMailing('Regatta');
        $waiting = self::storeRecipient($current, $anna);
        $other = self::storeRecipient(self::storeMailing('Grillabend'), self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));

        if (!$moduleRuns) {
            self::install(on: ['members'], off: ['mass_mail']);
        }
        self::service(MemberService::class)->delete(self::stored(Member::class, ['firstName' => 'Anna']));
        if (!$moduleRuns) {
            self::install(on: self::modules());
            self::runCron();
        }

        self::assertSame([$other->getMailMessageId()], self::mailIds());
        self::assertSame(RecipientState::Failed, self::recipientState($waitingEarlier));
        self::assertSame(RecipientState::Failed, self::recipientState($waiting));
        self::assertSame(MailingState::Done, self::mailingState($earlier));
        self::assertSame(MailingState::Done, self::mailingState($current));

        if ($moduleRuns) {
            self::mailServer()->sent = [];
            self::runCron();
        }
        self::assertSame(['bert@example.org'], self::sentTo());
        $kept = self::stored(Recipient::class, ['id' => $other->getId()]);
        self::assertSame('Bert Brandt', $kept->getName());
        self::assertSame('bert@example.org', $kept->getEmail());
        self::assertSame(RecipientState::Sent, $kept->getState());
    }
}
