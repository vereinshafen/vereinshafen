<?php

namespace Vereinshafen\Core\Tests\MassMail;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\MassMailTestCase;
use Vereinshafen\MassMail\RecipientFinder;
use Vereinshafen\MassMail\RecipientSelection;
use Vereinshafen\Members\Member\Member;
use Vereinshafen\Members\Member\MemberView;

final class RecipientFinderTest extends MassMailTestCase
{
    #[Test]
    public function MASS_01_SelectionIsNeverWiderThanChosen(): void
    {
        self::storeAddressee('Anna', 'Ankerberg', 'anna@example.org', status: self::storeStatus('Aktiv'));
        self::storeAddressee('Bert', 'Brandt', 'bert@example.org');
        self::storeAddressee('Cora', 'Carstens');
        self::storeAddressee('Dora', 'Dorn', 'dora@example.org', leftOn: Member::today()->modify('-1 day'));
        $finder = self::service(RecipientFinder::class);
        $names = static fn(MemberView $member): string => $member->firstName;

        $all = $finder->find(new RecipientSelection(true));
        self::assertSame(['Anna', 'Bert'], array_map($names, $all->reachable));
        self::assertSame(['Cora'], array_map($names, $all->withoutAddress));

        $nobody = $finder->find(new RecipientSelection(false));
        self::assertSame([], $nobody->reachable);
        self::assertSame([], $nobody->withoutAddress);
    }
}
