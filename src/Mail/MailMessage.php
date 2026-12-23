<?php

namespace Vereinshafen\Core\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/** One row of the outbox. It is written and changed by MailService and MailSender with SQL; the entity is for reading. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'core__mail_message')]
#[ORM\Index(name: 'idx_core__mail_message_state', columns: ['state', 'claimed_at'])]
final class MailMessage
{
    public const int STUCK_SECONDS = 600;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 600)]
        private string $recipient,
        #[ORM\Column(length: 255)]
        private string $subject,
        #[ORM\Column(type: 'text')]
        private string $body,
        #[ORM\Column(length: 20, enumType: MailState::class)]
        private MailState $state,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $error,
        #[ORM\Column(options: ['default' => 0])]
        private int $attempts,
        #[ORM\Column(length: 190, nullable: true)]
        private ?string $reference,
        #[ORM\Column]
        private DateTimeImmutable $createdAt,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $claimedAt,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $sentAt,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $html = null,
        #[ORM\Column(options: ['default' => false])]
        private bool $test = false,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $frame = null,
        #[ORM\Column(options: ['default' => false])]
        private bool $confidential = false,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecipient(): string
    {
        return $this->recipient;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getHtml(): ?string
    {
        return $this->html;
    }

    public function isTest(): bool
    {
        return $this->test;
    }

    public function isConfidential(): bool
    {
        return $this->confidential;
    }

    public function getFrame(): ?string
    {
        return $this->frame;
    }

    public function getState(): MailState
    {
        return $this->state;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getClaimedAt(): ?DateTimeImmutable
    {
        return $this->claimedAt;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    /** A row that stays in `sending` for more than 10 minutes belongs to a process that died. */
    public function isStuck(?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return $this->state === MailState::Sending
            && $this->claimedAt !== null
            && $this->claimedAt->modify('+' . self::STUCK_SECONDS . ' seconds') < $now;
    }
}
