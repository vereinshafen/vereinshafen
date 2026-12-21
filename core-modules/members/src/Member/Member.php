<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use LogicException;
use Vereinshafen\Members\Field\CustomValue;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldValue;
use Vereinshafen\Members\Rank\Rank;
use Vereinshafen\Members\Status\Status;

#[ORM\Entity]
#[ORM\Table(name: 'members__member')]
#[ORM\UniqueConstraint(name: 'uniq_members__member_email_key', columns: ['email_key'])]
#[ORM\Index(name: 'idx_members__member_status', columns: ['status_id'])]
#[ORM\Index(name: 'idx_members__member_rank', columns: ['rank_id'])]
final class Member
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'first_name', length: 100)]
    private string $firstName;

    #[ORM\Column(name: 'last_name', length: 100)]
    private string $lastName;

    #[ORM\Column(name: 'nickname', length: 100, nullable: true)]
    private ?string $nickname;

    #[ORM\Column(name: 'street', length: 190, nullable: true)]
    private ?string $street;

    #[ORM\Column(name: 'postal_code', length: 20, nullable: true)]
    private ?string $postalCode;

    #[ORM\Column(name: 'city', length: 100, nullable: true)]
    private ?string $city;

    #[ORM\Column(name: 'country', length: 2, nullable: true)]
    private ?string $country;

    #[ORM\Column(name: 'email', length: 190, nullable: true)]
    private ?string $email;

    #[ORM\Column(name: 'email_key', length: 190, nullable: true)]
    private ?string $emailKey = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'status_id', nullable: true)]
    private ?Status $status;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'rank_id', nullable: true)]
    private ?Rank $rank;

    /** @var Collection<int, FieldValue> by field id */
    #[ORM\OneToMany(targetEntity: FieldValue::class, mappedBy: 'member', indexBy: 'field_id', cascade: ['persist'], orphanRemoval: true)]
    private Collection $values;

    /** @var Collection<int, Period> */
    #[ORM\OneToMany(targetEntity: Period::class, mappedBy: 'member', cascade: ['persist'], orphanRemoval: true)]
    private Collection $periods;

    public function __construct(MemberInput $input)
    {
        $this->values = new ArrayCollection();
        $this->periods = new ArrayCollection();
        $this->update($input);
    }

    public function update(MemberInput $input): void
    {
        $this->firstName = $input->firstName;
        $this->lastName = $input->lastName;
        $this->nickname = $input->nickname;
        $this->street = $input->street;
        $this->postalCode = $input->postalCode;
        $this->city = $input->city;
        $this->country = $input->country;
        $this->email = $input->email;
        $this->emailKey = self::keyOfEmail($input->email);
        $this->status = $input->status;
        $this->rank = $input->rank;
        $this->replacePeriods($input->periods);
    }

    /** @param array<int, PeriodInput> $rows */
    private function replacePeriods(array $rows): void
    {
        if (PeriodRules::check($rows) !== []) {
            throw new LogicException('The periods break the rules of PeriodRules.');
        }
        $this->periods->clear();
        foreach ($rows as $row) {
            if ($row->joinedOn !== null) {
                $this->periods->add(new Period($this, $row->joinedOn, $row->leftOn));
            }
        }
    }

    /** @return list<Period> oldest first */
    public function getPeriods(): array
    {
        $periods = $this->periods->toArray();
        usort($periods, static fn(Period $a, Period $b): int => [$a->getJoinedOn(), $a->getId()] <=> [$b->getJoinedOn(), $b->getId()]);

        return $periods;
    }

    private function latestPeriod(): ?Period
    {
        $periods = $this->getPeriods();

        return $periods === [] ? null : $periods[array_key_last($periods)];
    }

    /** null removes the value */
    public function setValue(Field $field, ?string $stored): void
    {
        $key = self::keyOf($field);
        $existing = $this->values->get($key);
        if ($stored === null) {
            if ($existing !== null) {
                $this->values->remove($key);
            }

            return;
        }
        if ($existing !== null) {
            $existing->changeTo($stored);

            return;
        }
        $this->values->set($key, new FieldValue($this, $field, $stored));
    }

    public function value(Field $field): CustomValue
    {
        $existing = $this->values->get(self::keyOf($field));

        return new CustomValue($field->getType(), $field->getType()->decode($existing?->getValue()));
    }

    /** From the day after the leaving date of the latest period. */
    public function hasLeft(): bool
    {
        $leftOn = $this->getLeftOn();

        return $leftOn !== null && $leftOn->format('Y-m-d') < self::today()->format('Y-m-d');
    }

    /** The calendar day in Europe/Berlin. */
    public static function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone('Europe/Berlin'));
    }

    /** Trimmed and in lower case; null when empty. */
    public static function keyOfEmail(?string $email): ?string
    {
        $key = mb_strtolower(trim((string) $email));

        return $key === '' ? null : $key;
    }

    private static function keyOf(Field $field): int
    {
        return $field->getId() ?? throw new LogicException('The field is not saved yet.');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getNickname(): ?string
    {
        return $this->nickname;
    }

    public function getStreet(): ?string
    {
        return $this->street;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    /** Of the latest period. */
    public function getJoinedOn(): ?DateTimeImmutable
    {
        return $this->latestPeriod()?->getJoinedOn();
    }

    /** Of the latest period. */
    public function getLeftOn(): ?DateTimeImmutable
    {
        return $this->latestPeriod()?->getLeftOn();
    }

    public function getStatus(): ?Status
    {
        return $this->status;
    }

    public function getRank(): ?Rank
    {
        return $this->rank;
    }
}
