<?php

namespace Vereinshafen\Members\Member;

/** The one place that checks periods, in any order of the rows; blank rows are left out. */
final class PeriodRules
{
    /**
     * @param array<int, PeriodInput> $rows
     *
     * @return list<PeriodError>
     */
    public static function check(array $rows): array
    {
        $errors = [];
        $complete = [];
        foreach ($rows as $key => $row) {
            if ($row->joinedOn === null) {
                if ($row->leftOn !== null) {
                    $errors[] = new PeriodError($key, 'joined_on', 'member.error.joined_missing');
                }

                continue;
            }
            if ($row->leftOn !== null && $row->leftOn < $row->joinedOn) {
                $errors[] = new PeriodError($key, 'left_on', 'member.error.left_before_joined');
            }
            $complete[$key] = $row;
        }
        uasort($complete, static fn(PeriodInput $a, PeriodInput $b): int => $a->joinedOn <=> $b->joinedOn);
        $earlierKey = null;
        $earlier = null;
        foreach ($complete as $key => $row) {
            if ($earlier !== null) {
                if ($earlier->leftOn === null) {
                    $errors[] = new PeriodError((int) $earlierKey, 'left_on', 'member.error.period_open');
                } elseif ($row->joinedOn <= $earlier->leftOn) {
                    $errors[] = new PeriodError($key, 'joined_on', 'member.error.period_overlap');
                }
            }
            $earlierKey = $key;
            $earlier = $row;
        }

        return $errors;
    }
}
