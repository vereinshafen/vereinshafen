<?php

namespace Vereinshafen\Members\Member;

final readonly class MemberFilter
{
    /**
     * An empty list does not restrict; several ids widen, status and rank together narrow.
     *
     * @param list<int> $statusIds
     * @param list<int> $rankIds
     * @param string    $search    first and last name in either order, nickname, e-mail; case-insensitive
     */
    public function __construct(
        public array $statusIds = [],
        public array $rankIds = [],
        public bool $includeLeft = false,
        public string $search = '',
    ) {
    }
}
