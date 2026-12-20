<?php

namespace Vereinshafen\Finance\Intake;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Finance\Account\Account;

/** One import of a statement; by a file or another source. */
#[ORM\Entity]
#[ORM\Table(name: 'finance__intake')]
#[ORM\Index(name: 'idx_finance__intake_account', columns: ['account_id'])]
#[ORM\Index(name: 'idx_finance__intake_file', columns: ['file_id'])]
final class Intake
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'account_id', nullable: false)]
        private Account $account,
        #[ORM\Column(length: 50)]
        private string $source,
        #[ORM\Column(name: 'file_name', length: 255)]
        private string $fileName,
        #[ORM\Column(name: 'created_by', length: 190)]
        private string $createdBy,
        #[ORM\Column(name: 'closing_balance_cents', type: 'bigint', nullable: true)]
        private ?int $closingBalanceCents = null,
        #[ORM\Column(name: 'closing_date', type: Types::DATE_IMMUTABLE, nullable: true)]
        private ?DateTimeImmutable $closingDate = null,
        #[ORM\ManyToOne(targetEntity: StoredFile::class)]
        #[ORM\JoinColumn(name: 'file_id', nullable: true)]
        private ?StoredFile $file = null,
    ) {
        $this->createdAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function getFile(): ?StoredFile
    {
        return $this->file;
    }

    public function getClosingBalanceCents(): ?int
    {
        return $this->closingBalanceCents;
    }

    public function getClosingDate(): ?DateTimeImmutable
    {
        return $this->closingDate;
    }
}
