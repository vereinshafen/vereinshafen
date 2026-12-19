<?php

namespace Vereinshafen\Example;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'example__note')]
final class Note
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(length: 255)]
        private string $text,
    ) {
        $this->createdAt = new DateTimeImmutable();
    }

    public function getText(): string
    {
        return $this->text;
    }

    /** The date as the list shows it. */
    public function getCreatedOn(): string
    {
        return $this->createdAt->format('d.m.Y H:i');
    }
}
