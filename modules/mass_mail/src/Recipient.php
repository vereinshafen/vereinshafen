<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Members\Member\Member;

#[ORM\Entity]
#[ORM\Table(name: 'mass_mail__recipient')]
#[ORM\UniqueConstraint(name: 'uniq_mass_mail__recipient_member', columns: ['mailing_id', 'member_id'])]
#[ORM\Index(name: 'idx_mass_mail__recipient_member', columns: ['member_id'])]
#[ORM\Index(name: 'idx_mass_mail__recipient_mail', columns: ['mail_message_id'])]
final class Recipient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'mail_message_id', type: 'integer', nullable: true)]
    private ?int $mailMessageId = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'member_id', nullable: true, onDelete: 'SET NULL')]
    private ?Member $member;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'mailing_id', nullable: false, onDelete: 'CASCADE')]
        private Mailing $mailing,
        Member $member,
        #[ORM\Column(length: 201, nullable: true)]
        private ?string $name,
        #[ORM\Column(length: 190, nullable: true)]
        private ?string $email,
        #[ORM\Column(length: 20, enumType: RecipientState::class)]
        private RecipientState $state,
    ) {
        $this->member = $member;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMailing(): Mailing
    {
        return $this->mailing;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getState(): RecipientState
    {
        return $this->state;
    }

    public function getMailMessageId(): ?int
    {
        return $this->mailMessageId;
    }

    public function setMailMessageId(int $mailMessageId): void
    {
        $this->mailMessageId = $mailMessageId;
    }
}
