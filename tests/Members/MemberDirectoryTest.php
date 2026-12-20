<?php

namespace Vereinshafen\Core\Tests\Members;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\MembersTestCase;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\Member\MemberFilter;
use Vereinshafen\Members\Member\MemberView;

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
        $left->leftOn = Member::today()->modify('-1 day');
        $leavesToday = self::input('Dora', 'Dorn');
        $leavesToday->leftOn = Member::today();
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
}
