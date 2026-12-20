<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Booking\BookingKind;

final class BookingListTest extends FinanceTestCase
{
    #[Test]
    public function FIN_02_ListOfBookings(): void
    {
        $club = self::area();
        $festival = self::area('Sommerfest');
        $giro = self::storeAccount('Giro Nord', openedOn: '2024-01-01');
        $cash = self::storeAccount('Festkasse', $festival, AccountKind::Cash);
        self::storeBooking($giro, -23800, '2025-04-01', 'Plakate drucken', 'Blattwerk', [[$festival, null, -17800], [$festival, null, -6000]]);
        self::storeBooking($giro, 6000, '2025-03-01', 'Mitgliedsbeitrag', 'Ole Tidemann');
        self::storeBooking($cash, 4500, '2025-02-01', 'Standgeld');
        self::storeBooking($giro, 30000, '2025-01-20', 'Einzahlung', kind: BookingKind::Transfer);
        self::storeBooking(null, 0, '2025-01-10', 'Startgeld Fest', parts: [[$club, null, -5000], [$festival, null, 5000]], kind: BookingKind::AreaTransfer);
        self::storeBooking($giro, -1200, '2024-06-01', 'Porto', 'Post');

        foreach ([
            [['Plakate', 'Mitgliedsbeitrag', 'Standgeld', 'Einzahlung', 'Startgeld', 'Porto'], []],
            [['Plakate'], ['q' => 'drucken']],
            [['Plakate'], ['q' => 'blattwerk']],
            [['Plakate', 'Einzahlung', 'Mitgliedsbeitrag', 'Porto', 'Standgeld', 'Startgeld'], ['sort' => 'party']],
            [['Startgeld', 'Standgeld', 'Porto', 'Mitgliedsbeitrag', 'Einzahlung', 'Plakate'], ['sort' => '-party']],
            [['Standgeld'], ['filters' => ['account' => (string) $cash->getId()]]],
            [['Plakate', 'Standgeld', 'Startgeld'], ['filters' => ['area' => (string) $festival->getId()]]],
            [['Porto'], ['filters' => ['year' => '2024']]],
            [['Einzahlung', 'Startgeld'], ['filters' => ['hint' => 'transfer']]],
        ] as [$purposes, $query]) {
            $page = $this->client->request('GET', '/finance', $query);
            self::assertResponseStatusCodeSame(200);
            self::assertRows($purposes, $page);
        }
    }
}
