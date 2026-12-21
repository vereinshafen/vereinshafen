<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Members\Field\Field;

#[Autoconfigure(public: true)]
final class MemberService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly MailService $mails,
        private readonly MemberRepository $members,
    ) {
    }

    /** @param array<int, string|bool|DateTimeImmutable|null> $custom by field id; a field not named keeps its value */
    public function create(MemberInput $input, array $custom = []): Member
    {
        $this->assertFree($input->email, null);
        $member = new Member($input);
        $this->entityManager->persist($member);
        $this->write($member, $custom);

        return $member;
    }

    /** @param array<int, string|bool|DateTimeImmutable|null> $custom */
    public function update(Member $member, MemberInput $input, array $custom = []): void
    {
        $this->assertFree($input->email, $member->getId());
        $member->update($input);
        $this->write($member, $custom);
    }

    public function delete(Member $member): void
    {
        $id = (int) $member->getId();
        $email = $member->getEmail();
        $this->entityManager->wrapInTransaction(function () use ($member, $email): void {
            $this->entityManager->remove($member);
            $this->entityManager->flush();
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

    /** @param array<int, string|bool|DateTimeImmutable|null> $custom */
    private function write(Member $member, array $custom): void
    {
        foreach ($custom as $fieldId => $value) {
            $field = $this->entityManager->find(Field::class, $fieldId);
            if ($field !== null) {
                $member->setValue($field, $field->getType()->encode($value));
            }
        }
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new MemberEmailTakenException((string) $member->getEmail());
        }
        $this->dispatcher->dispatch(new MemberSaved((int) $member->getId()));
    }
}
