<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;

final class AccountPagesTest extends FinanceTestCase
{
    private const string LIST = '/finance/accounts';

    /** @return iterable<string, array{string, string, string, int, string}> kind, its text, opening balance as typed, in cents and as shown */
    public static function kinds(): iterable
    {
        yield 'bank account' => ['bank', 'Bankkonto', '1.250,00', 125000, "1.250,00\u{A0}€"];
        yield 'PayPal account' => ['paypal', 'PayPal-Konto', '316,2', 31620, "316,20\u{A0}€"];
        yield 'cash box' => ['cash', 'Barkasse', '0', 0, "0,00\u{A0}€"];
        yield 'negative opening balance' => ['bank', 'Bankkonto', '-80,50', -8050, "-80,50\u{A0}€"];
    }

    #[Test]
    #[DataProvider('kinds')]
    public function FIN_01_AccountsOfEachKind(string $kind, string $kindText, string $typed, int $cents, string $shown): void
    {
        $area = self::area('Sommerfest');
        $other = self::area('Wintermarkt');

        $this->save(self::LIST . '/new', ['name' => 'Testkonto', 'kind' => $kind, 'area' => (string) $area->getId(), 'opening_balance' => $typed, 'opening_date' => (new DateTimeImmutable(self::OPENED))->format('d.m.Y')]);
        self::assertResponseRedirects(self::LIST);
        $row = self::listRow('Testkonto', $this->client->followRedirect())->text();
        foreach ([$kindText, 'Sommerfest', $shown] as $text) {
            self::assertStringContainsString($text, $row);
        }
        $account = self::stored(Account::class, ['name' => 'Testkonto']);
        self::assertSame([$kind, $area->getId(), $cents, self::OPENED], self::values($account));

        $newKind = $kind === 'cash' ? 'bank' : 'cash';
        $this->save(self::LIST . '/' . $account->getId(), ['name' => 'Neuer Name', 'kind' => $newKind, 'area' => (string) $other->getId(), 'opening_balance' => '99,90', 'opening_date' => '31.12.2024']);
        self::assertResponseRedirects(self::LIST);
        $row = self::listRow('Neuer Name', $this->client->followRedirect())->text();
        foreach ([$newKind === 'cash' ? 'Barkasse' : 'Bankkonto', 'Wintermarkt', "99,90\u{A0}€"] as $text) {
            self::assertStringContainsString($text, $row);
        }
        $changed = self::stored(Account::class, []);
        self::assertSame($account->getId(), $changed->getId());
        self::assertSame([$newKind, $other->getId(), 9990, '2024-12-31'], self::values($changed));
    }

    #[Test]
    public function FIN_01_OpeningDateStaysBeforeBookings(): void
    {
        $account = self::storeAccount();
        self::storeBooking($account, 5000, '2025-03-05');
        self::storeBooking($account, -2000, '2025-02-10');
        $path = self::LIST . '/' . $account->getId();

        self::assertRefusedAt('opening_date', $this->save($path, ['name' => 'Neuer Name', 'opening_balance' => '10,00', 'opening_date' => '11.02.2025']));
        $stored = self::stored(Account::class, ['name' => 'Girokonto']);
        self::assertSame(0, $stored->getOpeningBalanceCents());
        self::assertSame(self::OPENED, $stored->getOpeningDate()->format('Y-m-d'));

        // The opening balance counts at the start of its day, so the day of the earliest booking is fine.
        $this->save($path, ['opening_date' => '10.02.2025']);
        self::assertResponseRedirects(self::LIST);
        self::assertSame('2025-02-10', self::stored(Account::class, ['name' => 'Girokonto'])->getOpeningDate()->format('Y-m-d'));

        // An empty area is refused at its field, not answered with an error page.
        $form = $this->client->request('GET', $path)->selectButton('Speichern')->form();
        $this->client->request('POST', $path, ['area' => ''] + $form->getPhpValues());
        self::assertRefusedAt('area', $this->client->getCrawler());

        // The area of an account stays offered, and selected, after it was archived.
        $area = self::stored(\Vereinshafen\Core\Area\Area::class, ['id' => $account->getArea()->getId()]);
        $area->archiveAt(new DateTimeImmutable());
        self::service(\Doctrine\ORM\EntityManagerInterface::class)->flush();
        $page = $this->client->request('GET', $path);
        self::assertCount(1, $page->filter(sprintf('select[name="area"] option[value="%d"][selected]', $area->getId())));
    }

    #[Test]
    public function FIN_11_ShownInTheList(): void
    {
        foreach (['Girokonto' => 12500, 'PayPal' => 11250] as $name => $stated) {
            $account = self::storeAccount($name, openingCents: 10000);
            self::storeBooking($account, 2500, '2025-02-01');
            self::storeIntake($account, $stated, '2025-02-28');
            self::storeBooking($account, -700, '2025-03-01');
        }
        self::storeAccount('Barkasse Nord', openingCents: 4200);

        $page = $this->client->request('GET', self::LIST);
        self::assertResponseStatusCodeSame(200);
        $matching = self::listRow('Girokonto', $page)->text();
        self::assertStringContainsString("118,00\u{A0}€", $matching);
        self::assertStringContainsString('stimmt überein', $matching);
        $differing = self::listRow('PayPal', $page)->text();
        self::assertStringContainsString("118,00\u{A0}€", $differing);
        self::assertStringContainsString("weicht um 12,50\u{A0}€ ab", $differing);
        $without = self::listRow('Barkasse Nord', $page)->text();
        self::assertStringContainsString("42,00\u{A0}€", $without);
        self::assertDoesNotMatchRegularExpression('/stimmt überein|weicht um/u', $without);
    }

    /** @return array{string, int|null, int, string} kind, area id, opening balance and its date */
    private static function values(Account $account): array
    {
        return [$account->getKind()->value, $account->getArea()->getId(), $account->getOpeningBalanceCents(), $account->getOpeningDate()->format('Y-m-d')];
    }
}
