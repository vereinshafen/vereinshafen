<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\AccountKind;

final class BalancesBoxTest extends FinanceTestCase
{
    private const string BOX = '[data-dashboard="boxes"] #dashboard-balances';

    #[Test]
    public function FIN_16_BalancesAndSum(): void
    {
        $giro = self::storeAccount('Giro Nord', openingCents: 800000);
        self::storeBooking($giro, 41237);
        $paypal = self::storeAccount('Onlinekasse', kind: AccountKind::Paypal, openingCents: -5000);
        $cash = self::storeAccount('Festkasse', self::area('Sommerfest'), AccountKind::Cash, 24500);

        $box = $this->client->request('GET', '/')->filter(self::BOX);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $box, 'The dashboard does not show the box of the balances once.');
        self::assertCount(3, $box->filter('[data-account]'));
        foreach ([
            ['Giro Nord', $giro, 'Bankkonto', 'Verein', "8.412,37\u{A0}€"],
            ['Onlinekasse', $paypal, 'PayPal-Konto', 'Verein', "-50,00\u{A0}€"],
            ['Festkasse', $cash, 'Barkasse', 'Sommerfest', "245,00\u{A0}€"],
        ] as [$name, $account, $kind, $area, $balance]) {
            $row = $box->filter('[data-account]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $name));
            self::assertCount(1, $row, sprintf('The box does not show "%s" once.', $name));
            foreach ([$kind, $area, $balance] as $text) {
                self::assertStringContainsString($text, $row->text());
            }
            self::assertLeadsToBookingsOf($account, $row->filter('a'));
        }
        self::assertStringContainsString("8.607,37\u{A0}€", $box->filter('[data-sum]')->text());
    }

    #[Test]
    public function UI_05_BoxFollowsTheRight(): void
    {
        $festival = self::area('Sommerfest');
        self::storeAccount('Giro Nord', openingCents: 800000);
        self::storeAccount('Festkasse', $festival, AccountKind::Cash, 24500);
        self::storeAccount('Pfandkasse', $festival, AccountKind::Cash, 5000);
        $without = self::principal('member:1', ['finance.configure']);
        $reader = self::principal('member:2', ['finance.read'], $festival);

        $page = $this->requestAs($without, '/');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter('#dashboard-balances'));

        $page = $this->requestAs($reader, '/');
        self::assertResponseStatusCodeSame(200);
        $box = $page->filter(self::BOX);
        self::assertCount(1, $box);
        self::assertCount(2, $box->filter('[data-account]'));
        self::assertStringNotContainsString('Giro Nord', $box->text());
        self::assertStringContainsString("295,00\u{A0}€", $box->filter('[data-sum]')->text());
    }

    #[Test]
    public function IMP_13_LastImportColumn(): void
    {
        $giro = self::storeAccount('Giro Nord');
        foreach (['2026-12-10 10:00:00', '2026-12-14 10:00:00'] as $at) {
            self::connection()->update('finance__intake', ['created_at' => new DateTimeImmutable($at, new DateTimeZone('UTC'))], ['id' => self::storeIntake($giro)->getId()], ['created_at' => Types::DATETIME_IMMUTABLE]);
        }
        self::storeAccount('Festkasse', kind: AccountKind::Cash);

        $box = $this->client->request('GET', '/')->filter(self::BOX);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $box, 'The dashboard does not show the box of the balances once.');
        $row = static fn(string $name): string => $box->filter('[data-account]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $name))->text();
        self::assertStringContainsString('Letzter Import', $box->text());
        self::assertStringContainsString('14.12.2026', $row('Giro Nord'));
        self::assertStringNotContainsString('10.12.2026', $row('Giro Nord'));
        self::assertStringContainsString('–', $row('Festkasse'));
    }
}
