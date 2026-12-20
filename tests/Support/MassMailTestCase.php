<?php

namespace Vereinshafen\Core\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Vereinshafen\Core\Background\CronRunner;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailSettingsStore;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Mail\MailTransportFactoryInterface;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\Recipient;
use Vereinshafen\MassMail\RecipientSelection;
use Vereinshafen\MassMail\RecipientState;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Rank\Rank;
use Vereinshafen\Members\Status\Status;

/**
 * Base of the tests of the module "mass_mail": it runs together with
 * "members". Mailings and recipients are written through the entities, not
 * the services.
 */
abstract class MassMailTestCase extends MembersTestCase
{
    protected static function modules(): array
    {
        return ['members', 'mass_mail'];
    }

    /** A member as a mail needs it; without $email it cannot be reached. */
    protected static function storeAddressee(
        string $firstName,
        string $lastName,
        ?string $email = null,
        ?string $nickname = null,
        ?Status $status = null,
        ?Rank $rank = null,
        ?DateTimeImmutable $leftOn = null,
    ): Member {
        $input = self::input($firstName, $lastName, $status, $rank);
        $input->email = $email;
        $input->nickname = $nickname;
        $input->leftOn = $leftOn;

        return self::storeMember($input);
    }

    protected static function storeMailing(string $subject = 'Sommerfest', string $body = 'Moin!', MailingState $state = MailingState::Sending, ?RecipientSelection $selection = null): Mailing
    {
        $mailing = self::store(new Mailing($subject, $body, $selection ?? new RecipientSelection(true), AdminFixture::USERNAME));
        if ($state !== MailingState::Draft) {
            // Only sending changes the state, the entity has no method for it.
            self::connection()->update('mass_mail__mailing', ['state' => $state->value], ['id' => $mailing->getId()]);
            self::service(EntityManagerInterface::class)->refresh($mailing);
        }

        return $mailing;
    }

    /**
     * The member as a recipient that waits for its queued mail, or as one
     * without an address. For another state use setMail() and
     * MailingTracker::align(), or runCron().
     */
    protected static function storeRecipient(Mailing $mailing, Member $member): Recipient
    {
        // The entities may come from before a request, which has an entity manager of its own.
        $mailing = self::stored(Mailing::class, ['id' => $mailing->getId()]);
        $member = self::service(EntityManagerInterface::class)->find(Member::class, $member->getId());
        self::assertInstanceOf(Member::class, $member);

        $name = $member->getFirstName() . ' ' . $member->getLastName();
        $email = $member->getEmail();
        $recipient = self::store(new Recipient($mailing, $member, $name, $email, $email === null ? RecipientState::NoAddress : RecipientState::Queued));
        if ($email !== null) {
            $recipient->setMailMessageId(self::service(MailService::class)->send(
                new MailAddress($email, $name),
                $mailing->getSubject(),
                $mailing->getBody(),
                'mass_mail:' . $recipient->getId()
            ));
            self::service(EntityManagerInterface::class)->flush();
        }

        return $recipient;
    }

    /**
     * Changes the mail of the recipient in the outbox without an event.
     *
     * @param string $claimed when its delivery began, e.g. "-11 minutes"
     */
    protected static function setMail(Recipient $recipient, MailState $state, string $claimed = 'now'): void
    {
        self::assertSame(1, self::connection()->update(
            'core__mail_message',
            ['state' => $state->value, 'claimed_at' => new DateTimeImmutable($claimed, new DateTimeZone('UTC'))],
            ['id' => $recipient->getMailMessageId()],
            ['claimed_at' => Types::DATETIME_IMMUTABLE]
        ));
    }

    protected static function mailingState(Mailing $mailing): MailingState
    {
        return self::stored(Mailing::class, ['id' => $mailing->getId()])->getState();
    }

    protected static function recipientState(Recipient $recipient): RecipientState
    {
        return self::stored(Recipient::class, ['id' => $recipient->getId()])->getState();
    }

    protected static function saveMailSettings(): void
    {
        $settings = new MailSettings('smtp.example.org', 587, MailEncryption::StartTls, '', '', 'verein@example.org', 'Segelverein');
        self::service(MailSettingsStore::class)->save($settings, false);
    }

    /** One background run: first the due tasks, then the queued mails. */
    protected static function runCron(): void
    {
        self::assertTrue(self::service(CronRunner::class)->run(), 'Another run holds the lock.');
    }

    protected static function mailServer(): RecordingTransportFactory
    {
        $server = self::service(MailTransportFactoryInterface::class);
        self::assertInstanceOf(RecordingTransportFactory::class, $server);

        return $server;
    }
}
