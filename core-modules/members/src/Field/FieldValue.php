<?php

namespace Vereinshafen\Members\Field;

use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Members\Member\Member;

/** The value of one custom field for one member; changed only through Member::setValue(). */
#[ORM\Entity]
#[ORM\Table(name: 'members__field_value')]
#[ORM\Index(name: 'idx_members__field_value_field', columns: ['field_id'])]
final class FieldValue
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(inversedBy: 'values')]
        #[ORM\JoinColumn(name: 'member_id', nullable: false, onDelete: 'CASCADE')]
        private Member $member,
        #[ORM\Id]
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'field_id', nullable: false, onDelete: 'CASCADE')]
        private Field $field,
        #[ORM\Column(type: 'text')]
        private string $value,
    ) {
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getField(): Field
    {
        return $this->field;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function changeTo(string $value): void
    {
        $this->value = $value;
    }
}
