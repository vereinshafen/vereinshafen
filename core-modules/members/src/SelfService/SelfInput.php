<?php

namespace Vereinshafen\Members\SelfService;

use Vereinshafen\Members\Member\Member;

/** What a member changes under "Meine Daten". */
final class SelfInput
{
    public ?string $nickname = null;
    public ?string $street = null;
    public ?string $postalCode = null;
    public ?string $city = null;
    public ?string $country = null;
    public string $email = '';

    public static function of(Member $member): self
    {
        $input = new self();
        $input->nickname = $member->getNickname();
        $input->street = $member->getStreet();
        $input->postalCode = $member->getPostalCode();
        $input->city = $member->getCity();
        $input->country = $member->getCountry();
        $input->email = (string) $member->getEmail();

        return $input;
    }
}
