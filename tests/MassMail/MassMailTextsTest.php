<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\GermanTexts;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\MailingService;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingTracker;

final class MassMailTextsTest extends MassMailTestCase
{
    use GermanTexts;

    #[Test]
    #[DataProvider('pages')]
    public function UI_01_PagesUseTheGermanCatalogue(string $path): void
    {
        $status = self::storeStatus('Aktiv');
        $rank = self::storeRank('Steuermann');
        $draft = self::storeMailing('Herbstfest', state: MailingState::Draft);
        self::storeMailing('Ansegeln', state: MailingState::Done);
        $mailing = self::storeMailing();
        // One recipient per state, one of them without its member.
        self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg', status: $status, rank: $rank));
        self::storeRecipient($mailing, self::storeAddressee('Bert', 'Brandt', 'bert@example.org'));
        self::setMail(self::storeRecipient($mailing, self::storeAddressee('Cora', 'Carstens', 'cora@example.org')), MailState::Sent);
        self::setMail(self::storeRecipient($mailing, self::storeAddressee('Dora', 'Dahl', 'dora@example.org')), MailState::Failed);
        $deleted = self::storeAddressee('Emil', 'Ewald', 'emil@example.org');
        self::setMail(self::storeRecipient($mailing, $deleted), MailState::Sending, '-11 minutes');
        self::connection()->delete('members__member', ['id' => $deleted->getId()]);
        self::service(MailingTracker::class)->align();
        if (str_contains($path, '{stopped}')) {
            $stopped = self::storeMailing('Absegeln');
            self::storeRecipient($stopped, self::storeAddressee('Fiete', 'Friese', 'fiete@example.org'));
            self::assertTrue(self::service(MailingService::class)->stop((int) $stopped->getId()));
            $path = strtr($path, ['{stopped}' => (string) $stopped->getId()]);
        }

        $this->client->enableProfiler();
        $this->client->request('GET', strtr($path, ['{draft}' => (string) $draft->getId(), '{mailing}' => (string) $mailing->getId()]));
        self::assertResponseStatusCodeSame(200);
        self::assertTextsAreGerman($this->client, 'mass_mail');
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'list' => ['/mass-mail'];
        yield 'compose page' => ['/mass-mail/new'];
        yield 'draft' => ['/mass-mail/{draft}/edit'];
        yield 'page of a mailing' => ['/mass-mail/{mailing}'];
        yield 'page of a stopped mailing' => ['/mass-mail/{stopped}'];
        yield 'settings' => ['/mass-mail/settings'];
    }
}
