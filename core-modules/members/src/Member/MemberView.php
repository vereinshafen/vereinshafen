<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;

/** A member as other modules see it. */
final readonly class MemberView
{
    /**
     * @param ?string                                           $status  name
     * @param ?string                                           $rank    name
     * @param array<string, string|bool|DateTimeImmutable|null> $custom  by field key
     * @param list<MembershipPeriod>                            $periods oldest first
     */
    public function __construct(
        public int $id,
        public string $firstName,
        public string $lastName,
        public ?string $nickname,
        public ?string $street,
        public ?string $postalCode,
        public ?string $city,
        public ?string $country,
        public ?string $email,
        public ?DateTimeImmutable $joinedOn,
        public ?DateTimeImmutable $leftOn,
        public bool $hasLeft,
        public ?string $status,
        public ?string $rank,
        public array $custom,
        public array $periods = [],
    ) {
    }
}
