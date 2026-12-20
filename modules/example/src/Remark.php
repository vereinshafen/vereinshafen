<?php

namespace Vereinshafen\Example;

use Doctrine\ORM\Mapping as ORM;

/** A remark on a member. The member id is a plain number: the table of the members module may be absent. */
#[ORM\Entity]
#[ORM\Table(name: 'example__remark')]
final class Remark
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'member_id', type: 'integer')]
        private int $memberId,
        #[ORM\Column(length: 255)]
        private string $text,
    ) {
    }

    public function getMemberId(): int
    {
        return $this->memberId;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function setText(string $text): void
    {
        $this->text = $text;
    }
}
