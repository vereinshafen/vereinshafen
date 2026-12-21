<?php

namespace Vereinshafen\Members\SelfService;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberEmailTakenException;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberRepository;
use Vereinshafen\Members\Member\MemberService;

/** What a member changes about themselves; everything else of the member stays as it is. */
final readonly class SelfService
{
    private const string LIFETIME = '+24 hours';

    public function __construct(
        private MemberService $members,
        private MemberRepository $repository,
        private EntityManagerInterface $entityManager,
        private MailService $mail,
        private ClockInterface $clock,
        private UrlGeneratorInterface $urls,
        #[Autowire('%env(APP_URL)%')]
        private string $appUrl,
    ) {
    }

    /**
     * A different e-mail address is not saved but confirmed first (requestEmail).
     *
     * @param array<int, string|bool|DateTimeImmutable|null> $custom by id of the fields the member may change
     *
     * @throws MemberEmailTakenException when the new address belongs to another member; nothing is saved then
     */
    public function save(Member $member, SelfInput $input, array $custom): SelfSaveResult
    {
        $email = trim($input->email);
        $different = Member::keyOfEmail($email) !== Member::keyOfEmail($member->getEmail());
        if ($different) {
            $this->assertFree($email, (int) $member->getId());
        }
        $data = MemberInput::of($member);
        $data->nickname = $input->nickname;
        $data->street = $input->street;
        $data->postalCode = $input->postalCode;
        $data->city = $input->city;
        $data->country = $input->country;
        $changed = $this->members->update($member, $data, $custom, 'member:' . $member->getId());
        if ($different) {
            $this->requestEmail($member, $email);
        }

        return new SelfSaveResult($changed, $different ? $email : null);
    }

    /**
     * Stores the new address with a fresh token (an earlier waiting one is replaced) and mails the link to it.
     *
     * @throws MemberEmailTakenException
     */
    public function requestEmail(Member $member, string $email): void
    {
        $id = (int) $member->getId();
        $this->assertFree($email, $id);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $until = $this->now()->modify(self::LIFETIME);
        $this->drop($id);
        $this->entityManager->persist(new EmailChange($id, $email, hash('sha256', $token), $until));
        $this->entityManager->flush();

        $name = trim($member->getFirstName() . ' ' . $member->getLastName());
        $this->mail->sendTemplate('members.email_confirm', new MailAddress($email, $name), [
            'name' => $name,
            'link' => rtrim($this->appUrl, '/') . $this->urls->generate('members_me_email', ['token' => $token]),
            'valid_until' => $until->setTimezone(new DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i'),
        ]);
    }

    /** The address a member waits to confirm, if any. */
    public function pendingEmail(Member $member): ?string
    {
        return $this->entityManager->find(EmailChange::class, (int) $member->getId())?->getNewEmail();
    }

    /** Whether the token belongs to a waiting address that has not expired. */
    public function isOpen(string $token): bool
    {
        return $this->find($token) !== null;
    }

    /** Sets the waiting address as the address of the member and mails a notice to the old one. */
    public function confirmEmail(string $token): EmailConfirmation
    {
        $change = $this->find($token);
        $member = $change === null ? null : $this->repository->find($change->getMemberId());
        if ($change === null || $member === null) {
            return EmailConfirmation::Invalid;
        }
        $old = $member->getEmail();
        $data = MemberInput::of($member);
        $data->email = $change->getNewEmail();
        try {
            $this->members->update($member, $data, [], 'member:' . $member->getId());
        } catch (MemberEmailTakenException) {
            $this->drop($member->getId() ?? 0);

            return EmailConfirmation::Taken;
        }
        $this->drop((int) $member->getId());
        if ($old !== null && trim($old) !== '') {
            $name = trim($member->getFirstName() . ' ' . $member->getLastName());
            $this->mail->sendTemplate('members.email_changed', new MailAddress($old, $name), ['name' => $name]);
        }

        return EmailConfirmation::Confirmed;
    }

    private function find(string $token): ?EmailChange
    {
        $found = $this->entityManager->getRepository(EmailChange::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);

        return $found === null || $found->getExpiresAt() <= $this->now() ? null : $found;
    }

    private function drop(int $memberId): void
    {
        $this->entityManager->createQuery('DELETE FROM ' . EmailChange::class . ' e WHERE e.memberId = :id')->setParameter('id', $memberId)->execute();
    }

    /** @throws MemberEmailTakenException */
    private function assertFree(string $email, int $ownId): void
    {
        $key = Member::keyOfEmail($email);
        if ($key !== null && ($this->repository->idOfEmailKey($key) ?? $ownId) !== $ownId) {
            throw new MemberEmailTakenException($email);
        }
    }

    private function now(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new DateTimeZone('UTC'));
    }
}
