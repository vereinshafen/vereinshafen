<?php

namespace Vereinshafen\Core\Tests\MassMail;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\MailingAttachments;
use Vereinshafen\MassMail\MailingService;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingTracker;
use Vereinshafen\MassMail\Recipient;
use Vereinshafen\MassMail\SendResult;

final class MailingDeletionTest extends MassMailTestCase
{
    private const string SETTINGS = '/mass-mail/settings';

    /** @return iterable<string, array{MailingState}> */
    public static function ends(): iterable
    {
        yield 'done' => [MailingState::Done];
        yield 'stopped' => [MailingState::Stopped];
    }

    #[Test]
    #[DataProvider('ends')]
    public function MASS_08_LeavesWithRecipientsAndMails(MailingState $end): void
    {
        $other = self::storeEnded('Ansegeln', MailingState::Done);
        $otherMails = self::mailIds();
        $mailing = self::storeEnded('Sommerfest', $end);
        self::assertGreaterThan(count($otherMails), count(self::mailIds()));

        $list = $this->confirm($mailing, 'remove', 'Endgültig löschen');

        self::assertRows(['Ansegeln'], $list);
        self::assertSame(['Ansegeln'], self::subjects());
        self::assertSame([$other->getId()], array_map(intval(...), self::connection()->fetchFirstColumn('SELECT DISTINCT mailing_id FROM mass_mail__recipient')));
        self::assertSame($otherMails, self::mailIds());
    }

    #[Test]
    public function MASS_08_NotWhileSending(): void
    {
        $mailing = self::storeEnded('Sommerfest', MailingState::Done);
        $path = '/mass-mail/' . $mailing->getId();
        $form = $this->client->request('GET', $path)->filter('form[action$="/remove"]')->selectButton('Endgültig löschen')->form();
        self::connection()->update('mass_mail__mailing', ['state' => MailingState::Sending->value], ['id' => $mailing->getId()]);
        $mails = self::mailIds();

        $this->client->submit($form);

        self::assertResponseRedirects($path);
        $page = LoginForm::followRedirects($this->client);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter('form[action$="/remove"]'), 'The page offers the deletion.');
        self::assertSame(MailingState::Sending, self::mailingState($mailing));
        self::assertSame(2, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM mass_mail__recipient'));
        self::assertSame($mails, self::mailIds());
    }

    /** @return iterable<string, array{string|null, list<string>}> */
    public static function periods(): iterable
    {
        yield 'never saved' => [null, []];
        yield '30 days' => ['30', ['done 31 days ago', 'stopped 31 days ago']];
    }

    /**
     * @param string|null  $days    what is saved; null: nothing
     * @param list<string> $deleted
     */
    #[Test]
    #[DataProvider('periods')]
    public function MASS_04_OwnPeriod(?string $days, array $deleted): void
    {
        self::endedAgo(31, self::storeEnded('done 31 days ago', MailingState::Done));
        self::endedAgo(31, self::storeEnded('stopped 31 days ago', MailingState::Stopped));
        self::endedAgo(29, self::storeEnded('done 29 days ago', MailingState::Done));
        self::endedAgo(29, self::storeEnded('stopped 29 days ago', MailingState::Stopped));
        self::storeMailing('draft', state: MailingState::Draft);
        $sending = self::storeMailing('being sent');
        self::setMail(self::storeRecipient($sending, self::storeAddressee('Dora', 'Dahl', 'dora@example.org')), MailState::Sending);
        // The period counts from the end, not from here.
        self::connection()->executeStatement("UPDATE mass_mail__mailing SET created_at = '2020-01-02 10:00:00'");
        $subjects = self::subjects();
        if ($days !== null) {
            $this->save(self::SETTINGS, ['keep_days' => $days]);
            self::assertResponseRedirects();
        }

        self::runCron();

        self::assertEqualsCanonicalizing($deleted, array_values(array_diff($subjects, self::subjects())));
    }

    #[Test]
    public function MASS_04_PeriodIsSetByTheAdministrator(): void
    {
        $writer = new TestPrincipal('member:2');
        $container = self::getContainer();
        AccessFixture::grant($container, AccessFixture::role($container, 'Schriftwart', ['mass_mail.send']), $writer->key(), null);

        self::assertSame('', $this->shownPeriod());
        $this->save(self::SETTINGS, ['keep_days' => '365']);
        self::assertResponseRedirects();
        self::assertSame('365', $this->shownPeriod());

        $form = $this->client->request('GET', self::SETTINGS)->selectButton('Speichern')->form(['keep_days' => '1']);
        foreach (['page' => fn() => $this->client->request('GET', self::SETTINGS), 'form' => fn() => $this->client->submit($form)] as $what => $request) {
            $this->logInAsAdministrator();
            $writer->during($this->client, $request);
            self::assertResponseStatusCodeSame(403, $what);
        }
        $this->logInAsAdministrator();
        self::assertSame('365', $this->shownPeriod());
    }

    /** @return iterable<string, array{bool}> */
    public static function attachedTo(): iterable
    {
        yield 'draft' => [false];
        yield 'sent one' => [true];
    }

    #[Test]
    #[DataProvider('attachedTo')]
    public function MASS_08_FilesLeaveWithTheMailing(bool $sent): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org');
        $mailing = self::storeMailing('Sommerfest', state: MailingState::Draft);
        $other = self::storeMailing('Ansegeln', state: MailingState::Draft);
        $attachments = self::service(MailingAttachments::class);
        self::assertSame([], $attachments->attach((int) $mailing->getId(), [self::upload('Einladung.txt', 'Moin'), self::upload('Anfahrt.txt', 'Am Steg')]));
        self::assertSame([], $attachments->attach((int) $other->getId(), [self::upload('Törnplan.txt', 'Nach Norden')]));
        self::assertStorageHolds('Einladung.txt', 'Anfahrt.txt', 'Törnplan.txt');

        if ($sent) {
            self::assertSame(SendResult::Sent, self::service(MailingService::class)->send((int) $mailing->getId()));
            self::setMail(self::stored(Recipient::class, ['name' => 'Anna Ankerberg']), MailState::Sent);
            self::service(MailingTracker::class)->align();
            $this->confirm($mailing, 'remove', 'Endgültig löschen');
        } else {
            $this->delete(sprintf('/mass-mail/%d/edit', $mailing->getId()), 'Entwurf löschen');
        }

        self::assertSame(['Ansegeln'], self::subjects());
        self::assertStorageHolds('Törnplan.txt');
    }

    /** A mailing to two members, one mail of which was sent; the other failed, or was still waiting when the mailing was stopped. */
    private static function storeEnded(string $subject, MailingState $end): Mailing
    {
        $mailing = self::storeMailing($subject);
        $key = str_replace(' ', '-', $subject);
        self::setMail(self::storeRecipient($mailing, self::storeAddressee('Anna', 'Ankerberg', 'anna-' . $key . '@example.org')), MailState::Sent);
        $second = self::storeRecipient($mailing, self::storeAddressee('Bert', 'Brandt', 'bert-' . $key . '@example.org'));
        if ($end === MailingState::Done) {
            self::setMail($second, MailState::Failed);
        }
        self::service(MailingTracker::class)->align();
        if ($end === MailingState::Stopped) {
            self::assertTrue(self::service(MailingService::class)->stop((int) $mailing->getId()));
        }
        self::assertSame($end, self::mailingState($mailing));

        return $mailing;
    }

    /** Moves the end of the mailing, which has just ended, into the past. */
    private static function endedAgo(int $days, Mailing $mailing): void
    {
        $criteria = ['id' => $mailing->getId()];
        $end = self::connection()->fetchOne('SELECT finished_at FROM mass_mail__mailing WHERE id = :id', $criteria);
        self::assertIsString($end, 'The mailing does not say when it ended.');
        $earlier = (new DateTimeImmutable($end))->modify('-' . $days . ' days');
        self::connection()->update('mass_mail__mailing', ['finished_at' => $earlier->format('Y-m-d H:i:s')], $criteria);
    }

    /** @return list<string> the subjects of all mailings */
    private static function subjects(): array
    {
        return array_map(strval(...), self::connection()->fetchFirstColumn('SELECT subject FROM mass_mail__mailing ORDER BY id'));
    }

    private function logInAsAdministrator(): void
    {
        $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
    }

    /** The period the settings page shows. */
    private function shownPeriod(): string
    {
        $page = $this->client->request('GET', self::SETTINGS);
        self::assertResponseStatusCodeSame(200);

        return (string) $page->filter('[name="keep_days"]')->attr('value');
    }
}
