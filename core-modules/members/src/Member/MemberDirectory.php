<?php

namespace Vereinshafen\Members\Member;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldRepository;
use Vereinshafen\Members\Rank\RankRepository;
use Vereinshafen\Members\Status\StatusRepository;

/** Published to other modules. */
#[Autoconfigure(public: true)]
final class MemberDirectory
{
    public function __construct(private readonly MemberRepository $members, private readonly FieldRepository $fields, private readonly StatusRepository $statuses, private readonly RankRepository $ranks)
    {
    }

    /** @throws MemberNotFoundException */
    public function get(int $id): MemberView
    {
        $member = $this->members->find($id) ?? throw new MemberNotFoundException($id);

        return $this->view($member, $this->fields->ordered());
    }

    /** The member with this address, compared trimmed and without case; also one who has left. */
    public function byEmail(string $email): ?MemberView
    {
        $member = $this->members->findByEmail($email);

        return $member === null ? null : $this->view($member, $this->fields->ordered());
    }

    /** @return list<MemberView> by last name, first name, id */
    public function find(MemberFilter $filter): array
    {
        $fields = $this->fields->ordered();

        return array_map(fn(Member $member): MemberView => $this->view($member, $fields), $this->members->findByFilter($filter));
    }

    public function counts(): MemberCounts
    {
        return $this->members->counts();
    }

    /** @return array<int, string> id => name, in the order of the module */
    public function statuses(): array
    {
        $names = [];
        foreach ($this->statuses->ordered() as $status) {
            $names[(int) $status->getId()] = $status->getName();
        }

        return $names;
    }

    /** @return array<int, string> id => name, in the order of the module */
    public function ranks(): array
    {
        $names = [];
        foreach ($this->ranks->ordered() as $rank) {
            $names[(int) $rank->getId()] = $rank->getName();
        }

        return $names;
    }

    /** @param list<Field> $fields */
    private function view(Member $member, array $fields): MemberView
    {
        $custom = [];
        foreach ($fields as $field) {
            $custom[$field->getKey()] = $member->value($field)->value;
        }

        return new MemberView(
            (int) $member->getId(),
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
            array_map(static fn(Period $period): MembershipPeriod => new MembershipPeriod($period->getJoinedOn(), $period->getLeftOn()), $member->getPeriods()),
        );
    }
}
