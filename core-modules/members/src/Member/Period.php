<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** One period of membership; changed only through Member::update(). */
#[ORM\Entity]
#[ORM\Table(name: 'members__period')]
#[ORM\Index(name: 'idx_members__period_member', columns: ['member_id'])]
final class Period
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'periods')]
        #[ORM\JoinColumn(name: 'member_id', nullable: false, onDelete: 'CASCADE')]
        private Member $member,
        #[ORM\Column(name: 'joined_on', type: Types::DATE_IMMUTABLE)]
        private DateTimeImmutable $joinedOn,
        #[ORM\Column(name: 'left_on', type: Types::DATE_IMMUTABLE, nullable: true)]
        private ?DateTimeImmutable $leftOn,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getJoinedOn(): DateTimeImmutable
    {
        return $this->joinedOn;
    }

    public function getLeftOn(): ?DateTimeImmutable
    {
        return $this->leftOn;
    }
}
