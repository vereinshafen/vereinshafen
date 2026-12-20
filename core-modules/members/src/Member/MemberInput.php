<?php

namespace Vereinshafen\Members\Member;

use Vereinshafen\Members\Rank\Rank;
use Vereinshafen\Members\Status\Status;

/** What the form fills. */
final class MemberInput
{
    public string $firstName = '';
    public string $lastName = '';
    public ?string $nickname = null;
    public ?string $street = null;
    public ?string $postalCode = null;
    public ?string $city = null;
    public ?string $country = 'DE';
    public ?string $email = null;
    /** @var array<int, PeriodInput> oldest first when made by of() */
    public array $periods = [];
    public ?Status $status = null;
    public ?Rank $rank = null;

    public static function of(Member $member): self
    {
        $input = new self();
        $input->firstName = $member->getFirstName();
        $input->lastName = $member->getLastName();
        $input->nickname = $member->getNickname();
        $input->street = $member->getStreet();
        $input->postalCode = $member->getPostalCode();
        $input->city = $member->getCity();
        $input->country = $member->getCountry();
        $input->email = $member->getEmail();
        $input->periods = array_map(static fn(Period $period): PeriodInput => new PeriodInput($period->getJoinedOn(), $period->getLeftOn()), $member->getPeriods());
        $input->status = $member->getStatus();
        $input->rank = $member->getRank();

        return $input;
    }
}
