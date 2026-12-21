<?php

namespace Vereinshafen\Members\SelfService;

use DateTimeImmutable;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberInput;
use Vereinshafen\Members\Member\MemberService;

/** What a member changes about themselves; everything else of the member stays as it is. */
final readonly class SelfService
{
    public function __construct(private MemberService $members)
    {
    }

    /**
     * A different e-mail address is not saved here (18-04).
     *
     * @param array<int, string|bool|DateTimeImmutable|null> $custom by id of the fields the member may change
     *
     * @return list<string> the changed field identifiers
     */
    public function save(Member $member, SelfInput $input, array $custom): array
    {
        $data = MemberInput::of($member);
        $data->nickname = $input->nickname;
        $data->street = $input->street;
        $data->postalCode = $input->postalCode;
        $data->city = $input->city;
        $data->country = $input->country;

        return $this->members->update($member, $data, $custom, 'member:' . $member->getId());
    }
}
