<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** One save of a member: which fields changed, never their values. */
#[ORM\Entity]
#[ORM\Table(name: 'members__change')]
#[ORM\Index(name: 'idx_members__change_member', columns: ['member_id'])]
final class MemberChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $at;

    /** @param list<string> $fields field identifiers, never values */
    public function __construct(
        #[ORM\Column(name: 'member_id', type: 'integer')]
        private int $memberId,
        DateTimeImmutable $at,
        #[ORM\Column(name: 'principal_key', length: 190)]
        private string $principalKey,
        #[ORM\Column(type: Types::JSON)]
        private array $fields,
    ) {
        $this->at = $at->setTimezone(new DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMemberId(): int
    {
        return $this->memberId;
    }

    public function getAt(): DateTimeImmutable
    {
        return $this->at;
    }

    public function getPrincipalKey(): string
    {
        return $this->principalKey;
    }

    /** @return list<string> */
    public function getFields(): array
    {
        return $this->fields;
    }
}
