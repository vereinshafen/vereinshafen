<?php

namespace Vereinshafen\Core\Tests\Members;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\Member\MemberFilter;
use Vereinshafen\Members\Member\MembershipPeriod;
use Vereinshafen\Members\Member\MemberView;
use Vereinshafen\Members\Member\PeriodInput;

final class MemberDirectoryTest extends MembersTestCase
{
    private const int UNKNOWN_ID = 999999;

    /** @return iterable<string, array{list<string>, list<string>, bool, string, list<string>}> */
    public static function filters(): iterable
    {
        yield 'no filter' => [[], [], false, '', ['Anna', 'Bert', 'Cora', 'Dora']];
        yield 'one status' => [['Aktiv'], [], false, '', ['Anna', 'Bert']];
        yield 'two statuses' => [['Aktiv', 'Passiv'], [], false, '', ['Anna', 'Bert', 'Cora']];
        yield 'one rank' => [[], ['Vollmitglied'], false, '', ['Anna', 'Cora']];
        yield 'status and rank' => [['Aktiv'], ['Vollmitglied'], false, '', ['Anna']];
        yield 'unknown status' => [['unknown'], [], false, '', []];
        yield 'unknown rank' => [[], ['unknown'], false, '', []];
        yield 'with those who left' => [[], [], true, '', ['Anna', 'Bert', 'Cora', 'Dora', 'Emil']];
        yield 'first and last name' => [[], [], false, 'bert BRANDT', ['Bert']];
        yield 'last and first name' => [[], [], false, 'brandt bert', ['Bert']];
        yield 'nickname' => [[], [], false, 'lotse', ['Cora']];
        yield 'e-mail' => [[], [], false, 'ANNA@example', ['Anna']];
        yield 'underscore in e-mail' => [[], [], false, 'bert_b@', ['Bert']];
        yield 'underscore is no wildcard' => [[], [], false, 'bertxb@', []];
    }

    /**
     * @param list<string> $statuses
     * @param list<string> $ranks
     * @param list<string> $expected first names
     */
    #[Test]
    #[DataProvider('filters')]
    public function MASS_01_FindsByStatusAndRank(array $statuses, array $ranks, bool $includeLeft, string $search, array $expected): void
    {
        $active = self::storeStatus('Aktiv');
        $passive = self::storeStatus('Passiv', 2);
        $full = self::storeRank('Vollmitglied');
        $youth = self::storeRank('Jugend');

        $left = self::input('Emil', 'Ehlers', $active, $full);
        $left->periods = [self::period('-1 year', '-1 day')];
        $leavesToday = self::input('Dora', 'Dorn');
        $leavesToday->periods = [self::period('-1 year', 'today')];
        $withNickname = self::input('Cora', 'Carstens', $passive, $full);
        $withNickname->nickname = 'Lotse';
        $withEmail = self::input('Anna', 'Ankerberg', $active, $full);
        $withEmail->email = 'anna@example.org';
        $underscore = self::input('Bert', 'Brandt', $active, $youth);
        $underscore->email = 'bert_b@example.org';
        foreach ([$left, $leavesToday, $withNickname, $underscore, $withEmail] as $input) {
            self::storeMember($input);
        }

        $ids = [
            'Aktiv' => (int) $active->getId(),
            'Passiv' => (int) $passive->getId(),
            'Vollmitglied' => (int) $full->getId(),
            'unknown' => self::UNKNOWN_ID,
        ];
        $idOf = static fn(string $name): int => $ids[$name];
        $found = self::service(MemberDirectory::class)->find(
            new MemberFilter(array_map($idOf, $statuses), array_map($idOf, $ranks), $includeLeft, $search)
        );

        self::assertSame($expected, array_map(static fn(MemberView $member): string => $member->firstName, $found));
    }

    /**
     * The periods as they are stored, the latest first, so the order of
     * storing cannot stand in for that of the dates.
     *
     * @return iterable<string, array{list<array{string, string|null}>, bool}>
     */
    public static function histories(): iterable
    {
        yield 'joined again' => [[['2021-05-01', null], ['2010-03-01', '2015-12-31']], false];
        yield 'ended yesterday' => [[['2020-02-01', '-1 day'], ['2012-01-01', '2016-06-30']], true];
        yield 'ends today' => [[['2018-04-01', 'today']], false];
        yield 'without a period' => [[], false];
    }

    /** @param list<array{string, string|null}> $periods */
    #[Test]
    #[DataProvider('histories')]
    public function MEM_09_ViewCarriesThePeriods(array $periods, bool $hasLeft): void
    {
        $input = self::input('Anna', 'Ankerberg');
        $input->periods = array_map(static fn(array $period): PeriodInput => self::period(...$period), $periods);
        $id = (int) self::storeMember($input)->getId();

        $day = static fn(?DateTimeImmutable $date): ?string => $date?->format('Y-m-d');
        $stored = array_map(static fn(PeriodInput $period): array => [$day($period->joinedOn), $day($period->leftOn)], $input->periods);
        $view = self::service(MemberDirectory::class)->get($id);
        self::assertSame(array_reverse($stored), array_map(static fn(MembershipPeriod $period): array => [$day($period->joinedOn), $day($period->leftOn)], $view->periods));
        self::assertSame($stored[0] ?? [null, null], [$day($view->joinedOn), $day($view->leftOn)]);
        self::assertSame($hasLeft, $view->hasLeft);
    }
}
