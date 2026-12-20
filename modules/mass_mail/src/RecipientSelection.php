<?php

namespace Vereinshafen\MassMail;

final readonly class RecipientSelection
{
    /**
     * @param list<int> $statusIds
     * @param list<int> $rankIds
     */
    public function __construct(public bool $all, public array $statusIds = [], public array $rankIds = [])
    {
    }

    /** @return array{who: 'all'|'selection', status_ids: list<int>, rank_ids: list<int>} */
    public function toArray(): array
    {
        return [
            'who' => $this->all ? 'all' : 'selection',
            'status_ids' => $this->statusIds,
            'rank_ids' => $this->rankIds,
        ];
    }

    /** @param array<string, mixed> $data anything but who=all is a selection */
    public static function fromArray(array $data): self
    {
        return new self(
            'all' === ($data['who'] ?? null),
            self::ids($data['status_ids'] ?? []),
            self::ids($data['rank_ids'] ?? []),
        );
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $ids = [];
        foreach ($value as $id) {
            if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}
