<?php

namespace Vereinshafen\Core\Tests\Support;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\MailingState;
use Vereinshafen\MassMail\MailingTracker;
use Vereinshafen\MassMail\Recipient;
use Vereinshafen\MassMail\RecipientSelection;
use Vereinshafen\MassMail\RecipientState;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\PeriodInput;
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

    /** A member as a mail needs it; without $email it cannot be reached, without $leftOn it has no membership period. */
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
        if ($leftOn !== null) {
            $input->periods = [new PeriodInput($leftOn->modify('-1 year'), $leftOn)];
        }

        return self::storeMember($input);
    }

    protected static function storeMailing(string $subject = 'Sommerfest', string $body = 'Moin!', MailingState $state = MailingState::Sending, ?RecipientSelection $selection = null): Mailing
    {
        $mailing = self::store(new Mailing($subject, $body, $selection ?? new RecipientSelection(true), AdminFixture::EMAIL));
        if ($state !== MailingState::Draft) {
            // Only sending changes the state, the entity has no method for it.
            self::connection()->update('mass_mail__mailing', ['state' => $state->value], ['id' => $mailing->getId()]);
            self::service(EntityManagerInterface::class)->refresh($mailing);
        }

        return $mailing;
    }

    /** Catching up is the system's work, as the scheduled task does it. */
    protected static function align(): void
    {
        ActsAs::bySystem(self::getContainer(), static fn() => self::service(MailingTracker::class)->align());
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
        self::setMailState((int) self::mailMessageIdOf($recipient), $state, $claimed);
    }

    /** The id of the mail in the outbox the recipient waits for, read by a query on the field as the module reads it; null without one. */
    protected static function mailMessageIdOf(Recipient $recipient): ?int
    {
        $id = self::service(EntityManagerInterface::class)
            ->createQuery('SELECT r.mailMessageId FROM ' . Recipient::class . ' r WHERE r.id = :id')
            ->setParameter('id', $recipient->getId())
            ->getSingleScalarResult();

        return $id === null ? null : (int) $id;
    }

    protected static function mailingState(Mailing $mailing): MailingState
    {
        return self::stored(Mailing::class, ['id' => $mailing->getId()])->getState();
    }

    protected static function recipientState(Recipient $recipient): RecipientState
    {
        return self::stored(Recipient::class, ['id' => $recipient->getId()])->getState();
    }

    /**
     * Opens the page of the mailing, presses the button in the dialog of the form with this action, and returns the page it leads to.
     *
     * @param string $action "stop" or "remove"
     */
    protected function confirm(Mailing $mailing, string $action, string $button): Crawler
    {
        $page = $this->client->request('GET', '/mass-mail/' . $mailing->getId());
        self::assertResponseStatusCodeSame(200);
        $this->client->submit($page->filter(sprintf('form[action$="/%s"]', $action))->selectButton($button)->form());
        $page = LoginForm::followRedirects($this->client);
        self::assertResponseStatusCodeSame(200);

        return $page;
    }
}
