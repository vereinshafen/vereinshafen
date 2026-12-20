<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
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
        $input->periods = array_map(static fn(Period $period): PeriodInput => new PeriodInput(self::day($period->getJoinedOn()), self::day($period->getLeftOn())), $member->getPeriods());
        $input->status = $member->getStatus();
        $input->rank = $member->getRank();

        return $input;
    }

    /** The calendar day as midnight in PHP's own zone, which the date input expects. */
    private static function day(?DateTimeImmutable $date): ?DateTimeImmutable
    {
        return $date === null ? null : new DateTimeImmutable($date->format('Y-m-d'));
    }
}
