<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\SelfService\EmailChange;

#[Autoconfigure(public: true)]
final class MemberService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly MailService $mails,
        private readonly MemberRepository $members,
        private readonly Security $security,
    ) {
    }

    /**
     * @param array<int, string|bool|DateTimeImmutable|null> $custom by field id; a field not named keeps its value
     * @param string|null                                    $author the principal key; null: the logged-in principal, 'system' without one
     */
    public function create(MemberInput $input, array $custom = [], ?string $author = null): Member
    {
        $this->assertFree($input->email, null);
        $member = new Member($input);
        $this->entityManager->persist($member);
        $this->write($member, $custom, [], $author);

        return $member;
    }

    /**
     * @param array<int, string|bool|DateTimeImmutable|null> $custom
     *
     * @return list<string> the changed field identifiers, empty when nothing differed
     */
    public function update(Member $member, MemberInput $input, array $custom = [], ?string $author = null): array
    {
        $this->assertFree($input->email, $member->getId());
        $before = $this->snapshot($member);
        $member->update($input);

        return $this->write($member, $custom, $before, $author);
    }

    public function delete(Member $member): void
    {
        $id = (int) $member->getId();
        $email = $member->getEmail();
        $this->entityManager->wrapInTransaction(function () use ($member, $email, $id): void {
            $this->entityManager->remove($member);
            $this->entityManager->flush();
            foreach ([MemberChange::class, EmailChange::class] as $class) {
                $this->entityManager->createQuery('DELETE FROM ' . $class . ' e WHERE e.memberId = :id')->setParameter('id', $id)->execute();
            }
            if ($email !== null && trim($email) !== '') {
                $this->mails->forgetAddress($email, $this->members->namesWithAddress($email));
            }
        });
        $this->dispatcher->dispatch(new MemberDeleted($id));
    }

    /** @throws MemberEmailTakenException */
    private function assertFree(?string $email, ?int $ownId): void
    {
        $key = Member::keyOfEmail($email);
        if ($key !== null && ($this->members->idOfEmailKey($key) ?? $ownId) !== $ownId) {
            throw new MemberEmailTakenException((string) $email);
        }
    }

    /**
     * @param array<int, string|bool|DateTimeImmutable|null> $custom
     * @param array<string, string>                          $before the snapshot before the change, empty when created
     *
     * @return list<string>
     */
    private function write(Member $member, array $custom, array $before, ?string $author): array
    {
        foreach ($custom as $fieldId => $value) {
            $field = $this->entityManager->find(Field::class, $fieldId);
            if ($field !== null) {
                $member->setValue($field, $field->getType()->encode($value));
            }
        }
        $changed = [];
        $after = $this->snapshot($member);
        foreach (array_unique([...array_keys($after), ...array_keys($before)]) as $key) {
            if (($before[$key] ?? '') !== ($after[$key] ?? '')) {
                $changed[] = $key;
            }
        }
        $isNew = $member->getId() === null;
        if (!$isNew && in_array('email', $changed, true)) {
            $this->entityManager->createQuery('DELETE FROM ' . EmailChange::class . ' e WHERE e.memberId = :id')->setParameter('id', $member->getId())->execute();
        }
        try {
            if ($changed !== [] && !$isNew) {
                $this->entityManager->persist($this->entry($member, $changed, $author));
            }
            $this->entityManager->flush();
            if ($isNew) {
                $this->entityManager->persist($this->entry($member, $changed, $author));
                $this->entityManager->flush();
            }
        } catch (UniqueConstraintViolationException) {
            throw new MemberEmailTakenException((string) $member->getEmail());
        }
        $old = trim($before['email'] ?? '');
        if (!$isNew && in_array('email', $changed, true) && $old !== '' && $this->authorKey($author) !== 'member:' . $member->getId()) {
            $name = trim($member->getFirstName() . ' ' . $member->getLastName());
            $new = trim((string) $member->getEmail());
            $this->mails->sendTemplate('members.email_changed_by_other', new MailAddress($old, $name), ['name' => $name, 'email' => $new === '' ? '(keine)' : $new]);
        }
        $this->dispatcher->dispatch(new MemberSaved((int) $member->getId(), $changed));

        return $changed;
    }

    /** @param list<string> $fields */
    private function entry(Member $member, array $fields, ?string $author): MemberChange
    {
        return new MemberChange((int) $member->getId(), new DateTimeImmutable('now', new DateTimeZone('UTC')), $this->authorKey($author), $fields);
    }

    private function authorKey(?string $author): string
    {
        $user = $this->security->getUser();

        return $author ?? ($user instanceof PrincipalInterface ? $user->key() : 'system');
    }

    /**
     * What the log compares, by field identifier; only fields with a value appear.
     *
     * @return array<string, string>
     */
    private function snapshot(Member $member): array
    {
        $values = [
            'first_name' => $member->getFirstName(),
            'last_name' => $member->getLastName(),
            'nickname' => $member->getNickname(),
            'street' => $member->getStreet(),
            'postal_code' => $member->getPostalCode(),
            'city' => $member->getCity(),
            'country' => $member->getCountry(),
            'email' => $member->getEmail(),
            'status' => $member->getStatus()?->getId(),
            'rank' => $member->getRank()?->getId(),
            'periods' => implode(';', array_map(
                static fn(Period $period): string => $period->getJoinedOn()->format('Y-m-d') . '|' . $period->getLeftOn()?->format('Y-m-d'),
                $member->getPeriods()
            )),
        ];
        foreach ($this->entityManager->getRepository(Field::class)->findAll() as $field) {
            $values['custom:' . $field->getLabel()] = $field->getType()->encode($member->value($field)->value);
        }

        return array_map(strval(...), array_filter($values, static fn(string|int|null $value): bool => $value !== null && $value !== ''));
    }
}
