<?php

namespace Vereinshafen\Members\SelfService;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Security\AdministratorContact;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberChangeLog;
use Vereinshafen\Members\Member\MemberEmailTakenException;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberRepository;
use Vereinshafen\Members\Member\MemberService;
use Vereinshafen\Members\Member\MemberWriter;

/** What a member changes about themselves; everything else of the member stays as it is. */
final readonly class SelfService
{
    private const string LIFETIME = '+24 hours';

    public function __construct(
        #[Autowire(service: 'members.member_writer')]
        private MemberWriter $writer,
        private MemberRepository $repository,
        private EntityManagerInterface $entityManager,
        private MailService $mail,
        private ClockInterface $clock,
        private AdministratorContact $administrator,
        private MemberChangeLog $log,
        private UrlGeneratorInterface $urls,
        #[Autowire('%env(APP_URL)%')]
        private string $appUrl,
        private Actor $actor,
        private SelfServiceAccess $access,
        private InputRules $rules,
    ) {
    }

    /**
     * The rules of SelfType: those of MemberService for the fields a member may change, the address required.
     *
     * @return array<string, list<Constraint>>
     */
    public static function constraints(): array
    {
        $rules = MemberService::constraints();

        return [
            'nickname' => $rules['nickname'],
            'email' => [new Assert\NotBlank(), ...$rules['email']],
            'street' => $rules['street'],
            'postal_code' => $rules['postal_code'],
            'city' => $rules['city'],
            'country' => $rules['country'],
        ];
    }

    /**
     * A different e-mail address is not saved but confirmed first (requestEmail).
     *
     * @param array<int, string|bool|DateTimeImmutable|null> $custom by id of the fields the member may change
     *
     * @throws AccessDeniedException     unless it is the member's own account and the switch is on
     * @throws InputRefusedException     the rules of SelfType, or a value for a field the member may not change
     * @throws MemberEmailTakenException when the new address belongs to another member; nothing is saved then
     */
    public function save(Member $member, SelfInput $input, array $custom): SelfSaveResult
    {
        $this->actor->requireOwn('member:' . $member->getId());
        if (!$this->access->enabled()) {
            throw new AccessDeniedException('The switch "edit own data" is off.');
        }
        $this->assertAllowed($input, $custom);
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
        $changed = $this->writer->update($member, $data, $custom, 'member:' . $member->getId());
        $this->notifyAdministrator($member, $changed);
        if ($different) {
            $this->requestEmail($member, $email);
        }

        return new SelfSaveResult($changed, $different ? $email : null);
    }

    /**
     * @param array<int, string|bool|DateTimeImmutable|null> $custom
     *
     * @throws InputRefusedException
     */
    private function assertAllowed(SelfInput $input, array $custom): void
    {
        $values = [
            'nickname' => $input->nickname,
            'email' => $input->email,
            'street' => $input->street,
            'postal_code' => $input->postalCode,
            'city' => $input->city,
            'country' => $input->country,
        ];
        $checks = [];
        foreach (self::constraints() as $name => $constraints) {
            $checks[$name] = [$values[$name], $constraints];
        }
        foreach (array_keys($custom) as $fieldId) {
            $field = $this->entityManager->find(Field::class, $fieldId);
            if ($field !== null && !$field->isMemberEditable()) {
                $checks['custom.f' . $fieldId] = [$fieldId, [new Assert\IsNull(message: 'This form should not contain extra fields.')]];
            }
        }
        $this->rules->check($checks);
    }

    /**
     * Stores the new address with a fresh token (an earlier waiting one is replaced) and mails the link to it; save checked the address.
     */
    private function requestEmail(Member $member, string $email): void
    {
        $id = (int) $member->getId();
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

    /**
     * Sets the waiting address as the address of the member and mails a notice to the old one.
     *
     * @throws AccessDeniedException unless the system acts
     */
    public function confirmEmail(string $token): EmailConfirmation
    {
        $this->actor->requireSystem();
        $change = $this->find($token);
        $member = $change === null ? null : $this->repository->find($change->getMemberId());
        if ($change === null || $member === null) {
            return EmailConfirmation::Invalid;
        }
        $old = $member->getEmail();
        $data = MemberInput::of($member);
        $data->email = $change->getNewEmail();
        try {
            $changed = $this->writer->update($member, $data, [], 'member:' . $member->getId());
        } catch (MemberEmailTakenException) {
            $this->drop($member->getId() ?? 0);

            return EmailConfirmation::Taken;
        }
        if ($old !== null && trim($old) !== '') {
            $name = trim($member->getFirstName() . ' ' . $member->getLastName());
            $this->mail->sendTemplate('members.email_changed', new MailAddress($old, $name), ['name' => $name]);
        }

        $this->notifyAdministrator($member, $changed);

        return EmailConfirmation::Confirmed;
    }

    /**
     * Mails the administrator which fields the member changed, never their values; nothing when none changed.
     *
     * @param list<string> $changed
     */
    private function notifyAdministrator(Member $member, array $changed): void
    {
        if ($changed === []) {
            return;
        }
        $this->mail->sendTemplate('members.self_change', $this->administrator->address(), [
            'name' => trim($member->getFirstName() . ' ' . $member->getLastName()),
            'fields' => implode(', ', $this->log->labels($changed)),
            'link' => rtrim($this->appUrl, '/') . $this->urls->generate('members_show', ['id' => $member->getId()]),
        ]);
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
