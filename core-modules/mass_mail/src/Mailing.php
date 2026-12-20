<?php

namespace Vereinshafen\MassMail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'mass_mail__mailing')]
final class Mailing
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $subject;

    #[ORM\Column(type: Types::TEXT)]
    private string $body;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'filter', type: Types::JSON)]
    private array $filter;

    #[ORM\Column(length: 20, enumType: MailingState::class)]
    private MailingState $state = MailingState::Draft;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'finished_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    public function __construct(
        string $subject,
        string $body,
        RecipientSelection $selection,
        #[ORM\Column(name: 'created_by', length: 190)]
        private string $createdBy,
    ) {
        $this->subject = $subject;
        $this->body = $body;
        $this->filter = $selection->toArray();
        $this->createdAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getSelection(): RecipientSelection
    {
        return RecipientSelection::fromArray($this->filter);
    }

    public function getState(): MailingState
    {
        return $this->state;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function change(string $subject, string $body, RecipientSelection $selection): void
    {
        $this->subject = $subject;
        $this->body = $body;
        $this->filter = $selection->toArray();
    }
}
