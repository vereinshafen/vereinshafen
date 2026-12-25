<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Core\Validation\RefusedMessage;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\SelfService\EmailChange;

/** Writes a member and its log entry; the author is given, so a step without a login can name the member who asked. */
final class MemberWriter
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly MailService $mails,
        private readonly MemberRepository $members,
        private readonly InputRules $rules,
    ) {
    }

    /** @param array<int, string|bool|DateTimeImmutable|null> $custom by field id; a field not named keeps its value */
    public function create(MemberInput $input, array $custom, string $author): Member
    {
        $fields = $this->assertValid($input, $custom);
        $this->assertFree($input->email, null);
        $member = new Member($input);
        $this->entityManager->persist($member);
        $this->write($member, $custom, $fields, [], $author);

        return $member;
    }

    /**
     * @param array<int, string|bool|DateTimeImmutable|null> $custom
     *
     * @return list<string> the changed field identifiers, empty when nothing differed
     */
    public function update(Member $member, MemberInput $input, array $custom, string $author): array
    {
        $fields = $this->assertValid($input, $custom);
        $this->assertFree($input->email, $member->getId());
        $before = $this->snapshot($member);
        $member->update($input);

        return $this->write($member, $custom, $fields, $before, $author);
    }

    /**
     * The rules of the fixed fields, the periods and the custom values a call sets, before anything is written.
     *
     * @param array<int, string|bool|DateTimeImmutable|null> $custom
     *
     * @return array<int, Field> the fields of the custom values, by id
     *
     * @throws InputRefusedException
     */
    private function assertValid(MemberInput $input, array $custom): array
    {
        $values = [
            'first_name' => $input->firstName,
            'last_name' => $input->lastName,
            'nickname' => $input->nickname,
            'email' => $input->email,
            'street' => $input->street,
            'postal_code' => $input->postalCode,
            'city' => $input->city,
            'country' => $input->country,
        ];
        $checks = [];
        $fields = [];
        foreach (MemberService::constraints() as $name => $constraints) {
            $checks[$name] = [$values[$name], $constraints];
        }
        $invalid = 'This value is not valid.';
        foreach ($custom as $fieldId => $value) {
            $field = $this->entityManager->find(Field::class, $fieldId);
            if ($field === null) {
                $checks['custom'] = [$fieldId, [new Assert\IsNull(message: $invalid)]];

                continue;
            }
            $fields[$fieldId] = $field;
            $checks['custom.f' . $fieldId] = [$value, $this->customRules($field, $value, $invalid)];
        }
        $refused = [];
        try {
            $this->rules->check($checks);
        } catch (InputRefusedException $e) {
            $refused = $e->fields;
        }
        $messages = array_map(static fn(PeriodError $error): RefusedMessage => new RefusedMessage($error->key, [], 'members'), PeriodRules::check($input->periods));
        if ($messages !== []) {
            $refused['periods'] = $messages;
        }
        if ($refused !== []) {
            throw new InputRefusedException($refused);
        }

        return $fields;
    }

    /** @return list<\Symfony\Component\Validator\Constraint> */
    private function customRules(Field $field, string|bool|DateTimeImmutable|null $value, string $invalid): array
    {
        if ($value === null || $value === '') {
            return $field->isRequired() ? [new Assert\NotBlank()] : [];
        }

        return match ($field->getType()) {
            FieldType::Text => [new Assert\Type('string', $invalid), new Assert\Length(max: 1000)],
            FieldType::Number => [new Assert\Type('string', $invalid), new Assert\Regex('/^-?\d{1,15}(\.\d{1,6})?$/', $invalid)],
            FieldType::Date => [new Assert\Type(DateTimeImmutable::class, $invalid)],
            FieldType::Boolean => [new Assert\Type('bool', $invalid)],
            FieldType::Choice => [new Assert\Type('string', $invalid), new Assert\Choice(choices: $field->getOptions())],
        };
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
     * @param array<int, Field>                              $fields the fields of the custom values, by id
     * @param array<string, string>                          $before the snapshot before the change, empty when created
     *
     * @return list<string>
     */
    private function write(Member $member, array $custom, array $fields, array $before, string $author): array
    {
        foreach ($custom as $fieldId => $value) {
            $field = $fields[$fieldId];
            $member->setValue($field, $field->getType()->encode($value));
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
        if (!$isNew && in_array('email', $changed, true) && $old !== '' && $author !== 'member:' . $member->getId()) {
            $name = trim($member->getFirstName() . ' ' . $member->getLastName());
            $new = trim((string) $member->getEmail());
            $this->mails->sendTemplate('members.email_changed_by_other', new MailAddress($old, $name), ['name' => $name, 'email' => $new === '' ? '(keine)' : $new]);
        }
        $this->dispatcher->dispatch(new MemberSaved((int) $member->getId(), $changed));

        return $changed;
    }

    /** @param list<string> $fields */
    private function entry(Member $member, array $fields, string $author): MemberChange
    {
        return new MemberChange((int) $member->getId(), new DateTimeImmutable('now', new DateTimeZone('UTC')), $author, $fields);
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
