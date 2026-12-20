<?php

namespace Vereinshafen\MassMail;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\Member\MemberFilter;

#[Autoconfigure(public: true)]
final class RecipientFinder
{
    public function __construct(private readonly MemberDirectory $members)
    {
    }

    /** A selection without any id finds nobody; nobody who has left is ever found. */
    public function find(RecipientSelection $selection): RecipientSet
    {
        if (!$selection->all && $selection->statusIds === [] && $selection->rankIds === []) {
            return new RecipientSet([], []);
        }

        $filter = $selection->all ? new MemberFilter() : new MemberFilter($selection->statusIds, $selection->rankIds);
        $reachable = [];
        $withoutAddress = [];
        foreach ($this->members->find($filter) as $member) {
            if ($member->email === null || trim($member->email) === '') {
                $withoutAddress[] = $member;
            } else {
                $reachable[] = $member;
            }
        }

        return new RecipientSet($reachable, $withoutAddress);
    }
}
