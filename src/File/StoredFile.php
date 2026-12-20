<?php

namespace Vereinshafen\Core\File;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** One row of core__file; written by FileStorage with SQL, the entity is for reading. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'core__file')]
final class StoredFile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 64)]
        private string $owner,
        #[ORM\Column(length: 255)]
        private string $originalName,
        #[ORM\Column(length: 64)]
        private string $storedName,
        #[ORM\Column(length: 255)]
        private string $mimeType,
        #[ORM\Column(type: 'bigint')]
        private int|string $size,
        #[ORM\Column(length: 64)]
        private string $sha256,
        #[ORM\Column]
        private DateTimeImmutable $createdAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): string
    {
        return $this->owner;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getStoredName(): string
    {
        return $this->storedName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return (int) $this->size;
    }

    public function getSha256(): string
    {
        return $this->sha256;
    }
}
