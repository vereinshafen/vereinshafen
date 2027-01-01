<?php

namespace Vereinshafen\Settings\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** One stored setting: its name and its text value. */
#[ORM\Entity]
class Setting
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 255)]
        private string $name,
        #[ORM\Column(type: Types::TEXT)]
        private string $value
    ) {
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function setValue(string $value): void
    {
        $this->value = $value;
    }
}
