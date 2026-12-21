<?php

namespace Vereinshafen\Members\Field;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FieldRepository::class)]
#[ORM\Table(name: 'members__field')]
#[ORM\UniqueConstraint(name: 'uniq_members__field_key', columns: ['key'])]
#[ORM\UniqueConstraint(name: 'uniq_members__field_label', columns: ['label'])]
final class Field
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** @param list<string> $options */
    public function __construct(
        #[ORM\Column(name: '`key`', length: 64)]
        private readonly string $key,
        #[ORM\Column(length: 100)]
        private string $label,
        #[ORM\Column(length: 20, enumType: FieldType::class)]
        private readonly FieldType $type,
        #[ORM\Column(type: Types::JSON)]
        private array $options,
        #[ORM\Column(type: 'integer')]
        private int $position,
        #[ORM\Column(name: 'in_list', type: 'boolean')]
        private bool $inList,
        #[ORM\Column(type: 'boolean')]
        private bool $required = false,
        #[ORM\Column(name: 'member_editable', type: 'boolean', options: ['default' => false])]
        private bool $memberEditable = false,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getType(): FieldType
    {
        return $this->type;
    }

    /** @return list<string> */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function isInList(): bool
    {
        return $this->inList;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function isMemberEditable(): bool
    {
        return $this->memberEditable;
    }

    /** @param list<string> $options */
    public function update(string $label, array $options, int $position, bool $inList, bool $required = false, bool $memberEditable = false): void
    {
        $this->label = $label;
        $this->options = $options;
        $this->position = $position;
        $this->inList = $inList;
        $this->required = $required;
        $this->memberEditable = $memberEditable;
    }
}
