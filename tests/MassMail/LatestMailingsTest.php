<?php

namespace Vereinshafen\Core\Tests\MassMail;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingTracker;

final class LatestMailingsTest extends MassMailTestCase
{
    private const string BOX = '[data-dashboard="boxes"] #dashboard-mailings';
    private const string ITEM = '.list-group-item';

    #[Test]
    public function MASS_09_LatestMailings(): void
    {
        $anna = self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        $bert = self::storeAddressee('Bert', 'Brandt', 'bert@example.org');
        $cora = self::storeAddressee('Cora', 'Carstens');
        // Neither the order of storing nor that of creation is the one of the box; the times are UTC.
        /** @var array<string, int> $ids */
        $ids = [];
        foreach ([
            ['Wintermarkt', MailingState::Done, '2026-11-01 10:00:00', '2026-12-30 23:30:00', [$anna, $bert, $cora]],
            ['Absegeln', MailingState::Done, '2026-12-05 10:00:00', '2026-12-05 11:00:00', [$anna]],
            ['Sommerfest', MailingState::Sending, '2026-12-20 10:00:00', null, [$anna, $bert]],
            ['Ansegeln', MailingState::Stopped, '2026-10-01 10:00:00', '2026-12-10 10:00:00', [$bert]],
            ['Entwurf', MailingState::Draft, '2026-12-31 10:00:00', null, []],
        ] as [$subject, $state, $created, $finished, $members]) {
            $mailing = self::storeMailing($subject, state: $state);
            $ids[$subject] = (int) $mailing->getId();
            foreach ($members as $member) {
                self::storeRecipient($mailing, $member);
            }
            self::connection()->update('mass_mail__mailing', ['created_at' => $created, 'finished_at' => $finished], ['id' => $mailing->getId()]);
        }
        self::service(EntityManagerInterface::class)->clear();

        $box = $this->box();
        $items = $box->filter(self::ITEM);
        self::assertCount(3, $items);
        foreach ([['Wintermarkt', '31.12.2026 · 2 Empfänger'], ['Sommerfest', '20.12.2026 · 2 Empfänger'], ['Ansegeln', '10.12.2026 · 1 Empfänger']] as $index => [$subject, $line]) {
            $item = $items->eq($index);
            self::assertSame('/mass-mail/' . $ids[$subject], $item->selectLink($subject)->attr('href'));
            self::assertStringContainsString($line, $item->text());
        }
        self::assertLeadsToWriting($box);
    }

    /**
     * The mails of the recipients: "sent", "failed", "unclear" or "queued".
     *
     * @return iterable<string, array{MailingState, list<string>, string, string}>
     */
    public static function states(): iterable
    {
        yield 'all sent' => [MailingState::Done, ['sent', 'sent'], 'Gesendet', 'success'];
        yield 'two failed' => [MailingState::Done, ['sent', 'failed', 'failed'], '2 fehlgeschlagen', 'danger'];
        yield 'one failed and still sending' => [MailingState::Sending, ['failed', 'queued'], '1 fehlgeschlagen', 'danger'];
        yield 'sending' => [MailingState::Sending, ['sent', 'queued'], 'Wird gesendet', 'info'];
        yield 'stopped' => [MailingState::Stopped, ['sent'], 'Gestoppt', 'warning'];
        yield 'one unclear' => [MailingState::Done, ['sent', 'unclear'], '1 unklar', 'warning'];
    }

    /** @param list<string> $mails */
    #[Test]
    #[DataProvider('states')]
    public function MASS_09_State(MailingState $state, array $mails, string $text, string $color): void
    {
        $mailing = self::storeMailing();
        foreach ($mails as $index => $mail) {
            $recipient = self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg' . $index, sprintf('anna%d@example.org', $index)));
            match ($mail) {
                'sent' => self::setMail($recipient, MailState::Sent),
                'failed' => self::setMail($recipient, MailState::Failed),
                'unclear' => self::setMail($recipient, MailState::Sending, '-11 minutes'),
                default => null,
            };
        }
        self::service(MailingTracker::class)->align();
        if ($state !== MailingState::Sending) {
            self::connection()->update('mass_mail__mailing', ['state' => $state->value, 'finished_at' => '2026-12-10 10:00:00'], ['id' => $mailing->getId()]);
        }
        self::assertSame($state, self::mailingState($mailing));

        $badge = $this->box()->filter(self::ITEM . ' .badge');
        self::assertCount(1, $badge);
        self::assertSame($text, $badge->text());
        self::assertStringContainsString(sprintf('bg-%s-lt', $color), (string) $badge->attr('class'));
    }

    #[Test]
    public function MASS_09_NoneYet(): void
    {
        self::storeMailing('Entwurf', state: MailingState::Draft);

        $box = $this->box();
        self::assertStringContainsString('Noch keine Serienmail gesendet.', $box->text());
        self::assertStringNotContainsString('Entwurf', $box->text());
        self::assertLeadsToWriting($box);
    }

    #[Test]
    public function UI_05_BoxNeedsTheRight(): void
    {
        $container = self::getContainer();
        $writer = new TestPrincipal('member:2');
        $reader = new TestPrincipal('member:1');
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart', ['mass_mail.send']), $writer->key(), null);
        AccessFixture::grant($container, AccessFixture::role($container, 'Leser', ['members.read']), $reader->key(), null);

        foreach ([[$writer, 1], [$reader, 0]] as [$account, $boxes]) {
            $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
            $account->during($this->client, fn() => $this->client->request('GET', '/'));
            self::assertResponseStatusCodeSame(200);
            self::assertCount($boxes, $this->client->getCrawler()->filter('#dashboard-mailings'), $account->key());
        }
    }

    private function box(): Crawler
    {
        $box = $this->client->request('GET', '/')->filter(self::BOX);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $box, 'The dashboard does not show the box of the mass mails once.');
        self::assertStringContainsString('Letzte Serienmails', $box->text());

        return $box;
    }

    private static function assertLeadsToWriting(Crawler $box): void
    {
        $link = $box->selectLink('Serienmail schreiben');
        self::assertCount(1, $link, 'The box does not lead to writing a mass mail.');
        self::assertSame('/mass-mail/new', $link->attr('href'));
    }
}
