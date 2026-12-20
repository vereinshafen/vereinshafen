<?php

namespace Vereinshafen\Members\Member;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Members\Field\FieldRepository;

/** Published to other modules. */
#[Autoconfigure(public: true)]
final class MemberDirectory
{
    public function __construct(private readonly MemberRepository $members, private readonly FieldRepository $fields)
    {
    }

    /** @throws MemberNotFoundException */
    public function get(int $id): MemberView
    {
        $member = $this->members->find($id) ?? throw new MemberNotFoundException($id);
        $custom = [];
        foreach ($this->fields->ordered() as $field) {
            $custom[$field->getKey()] = $member->value($field)->value;
        }

        return new MemberView(
            $id,
            $member->getFirstName(),
            $member->getLastName(),
            $member->getNickname(),
            $member->getStreet(),
            $member->getPostalCode(),
            $member->getCity(),
            $member->getCountry(),
            $member->getEmail(),
            $member->getJoinedOn(),
            $member->getLeftOn(),
            $member->hasLeft(),
            $member->getStatus()?->getName(),
            $member->getRank()?->getName(),
            $custom,
        );
    }
}
