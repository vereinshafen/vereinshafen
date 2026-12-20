<?php

namespace Vereinshafen\MassMail;

use Vereinshafen\Members\Member\MemberView;

final readonly class RecipientSet
{
    /**
     * @param list<MemberView> $reachable
     * @param list<MemberView> $withoutAddress
     */
    public function __construct(public array $reachable, public array $withoutAddress)
    {
    }
}
