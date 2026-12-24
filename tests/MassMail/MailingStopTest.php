<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingTracker;
use Vereinshafen\MassMail\RecipientState;

final class MailingStopTest extends MassMailTestCase
{
    #[Test]
    public function MASS_07_RestStaysUnsent(): void
    {
        // One mail server for all requests and runs.
        $this->client->disableReboot();
        self::saveMailSettings();
        $mailing = self::storeMailing('Sommerfest');
        $sent = self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org'));
        $onItsWay = self::storeRecipient($mailing, self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));
        $waiting = [
            'Cora Carstens' => self::storeRecipient($mailing, self::storeAddressee('Cora', 'Carstens', 'cora@example.org')),
            'Dora Dahl' => self::storeRecipient($mailing, self::storeAddressee('Dora', 'Dahl', 'dora@example.org')),
        ];
        $kept = [self::mailMessageIdOf($sent), self::mailMessageIdOf($onItsWay)];
        self::setMail($sent, MailState::Sent);
        self::setMail($onItsWay, MailState::Sending);
        self::service(MailingTracker::class)->align();

        $page = $this->confirm($mailing, 'stop', 'Jetzt stoppen')->filter('main');

        self::assertSame(MailingState::Stopped, self::mailingState($mailing));
        self::assertStringContainsString('Sommerfest', $page->text());
        self::assertStringContainsString('Gestoppt', $this->client->request('GET', '/mass-mail')->filter('[data-list-row]')->text());
        foreach (array_keys($waiting) as $name) {
            $row = $page->filter('[data-recipient]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $name));
            self::assertCount(1, $row, sprintf('The page does not show "%s" once.', $name));
            self::assertStringContainsString('nicht gesendet', $row->text());
        }
        self::assertSame($kept, self::mailIds(), 'The outbox does not hold the mails that left, and only those.');
        self::assertSame(RecipientState::Queued, self::recipientState($onItsWay));

        self::setMail($onItsWay, MailState::Sent);
        self::runCron();
        self::assertSame([], self::sentTo(), 'A mail left after the stop.');
        self::assertSame(RecipientState::Sent, self::recipientState($sent));
        self::assertSame(RecipientState::Sent, self::recipientState($onItsWay));
        foreach ($waiting as $name => $recipient) {
            self::assertSame(RecipientState::Unsent, self::recipientState($recipient), $name);
        }
        self::assertSame(MailingState::Stopped, self::mailingState($mailing));
    }
}
