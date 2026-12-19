<?php

namespace Vereinshafen\Core\Access;

/** The areas a principal may use a right in: all of them or a list. */
final readonly class AreaSelection
{
    /** @param list<int>|null $ids null: all areas */
    private function __construct(private ?array $ids)
    {
    }

    public static function all(): self
    {
        return new self(null);
    }

    /** @param list<int> $ids */
    public static function only(array $ids): self
    {
        return new self(array_values(array_unique($ids)));
    }

    public function isAll(): bool
    {
        return null === $this->ids;
    }

    /** @return list<int> empty when isAll() */
    public function ids(): array
    {
        return $this->ids ?? [];
    }

    public function contains(int $areaId): bool
    {
        return null === $this->ids || \in_array($areaId, $this->ids, true);
    }
}
