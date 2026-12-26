<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Account\AccountService;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Import\ImportRefusal;
use Vereinshafen\Finance\Import\ImportService;

final class AccountKindsTest extends FinanceTestCase
{
    private const string LIST = '/finance/accounts';
    private const string BOX = '[data-dashboard="boxes"] #dashboard-balances';
    private const string LEDGER = 'Kassenbuch des Fixture';
    private const string UNKNOWN = 'Unbekannte Kontoart';

    /** The fixture module adds the kind "ledger"; a test switches it off with switchLedgerOff(). */
    protected static function modules(): array
    {
        return ['finance', 'ledger'];
    }

    #[Test]
    public function FIN_24_FormOffersModuleKind(): void
    {
        $offered = $this->offeredKinds();
        self::assertContains(self::LEDGER, $offered);
        self::assertContains('Bankkonto', $offered);
        self::assertContains('Barkasse', $offered);
        $sorted = $offered;
        sort($sorted, SORT_STRING | SORT_FLAG_CASE);
        self::assertSame($sorted, $offered, 'The kinds are not sorted by name.');

        $this->switchLedgerOff();
        $offered = $this->offeredKinds();
        self::assertNotContains(self::LEDGER, $offered);
        self::assertContains('Bankkonto', $offered);
        self::assertCount(0, $this->client->getCrawler()->filter('select[name="kind"] option[value="ledger"]'));
    }

    #[Test]
    public function FIN_24_UnknownKeyRefused(): void
    {
        self::actAs();
        $refusal = null;
        try {
            self::service(AccountService::class)->create('Testkonto', 'unknown_kind', self::area(), 0, new DateTimeImmutable(self::OPENED));
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        } finally {
            self::resetEntityManager();
        }
        self::assertNotNull($refusal, 'An account of a kind no module provides was created.');
        self::assertSame(['kind'], array_keys($refusal->fields));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__account'));
    }

    /** @return iterable<string, array{string, string|null, bool}> the identifier as typed, the stored one, whether it is refused */
    public static function identifiers(): iterable
    {
        yield 'ledger refused' => ['AB-12', null, true];
        yield 'ledger accepted' => ['4711', '4711', false];
        yield 'ledger empty' => ['', null, false];
    }

    #[Test]
    #[DataProvider('identifiers')]
    public function FIN_24_IdentifierCheckOfKind(string $typed, ?string $stored, bool $refused): void
    {
        $page = $this->save(self::LIST . '/new', ['name' => 'Kassenbuch Nord', 'kind' => 'ledger', 'area' => (string) self::area()->getId(), 'identifier' => $typed, 'opening_balance' => '0', 'opening_date' => '01.01.2025']);

        if ($refused) {
            self::assertRefusedAt('identifier', $page);
            self::assertStringContainsString('Die Buchnummer besteht nur aus Ziffern.', self::identifierRow($page)->filter('.invalid-feedback')->text());
            self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__account'));

            return;
        }
        self::assertResponseRedirects(self::LIST);
        $account = self::stored(Account::class, ['name' => 'Kassenbuch Nord']);
        self::assertSame(['ledger', $stored], [$account->getKind(), $account->getIdentifier()]);
    }

    /** @return iterable<string, array{string, string}> key of the kind and its name */
    public static function kindNames(): iterable
    {
        yield 'ledger' => ['ledger', self::LEDGER];
        yield 'bank' => ['bank', 'Bankkonto'];
        yield 'cash' => ['cash', 'Barkasse'];
    }

    #[Test]
    #[DataProvider('kindNames')]
    public function FIN_24_ListAndDashboardNameKind(string $kind, string $name): void
    {
        self::storeAccount('Testkonto', kind: $kind);

        self::assertStringContainsString($name, self::listRow('Testkonto', $this->client->request('GET', self::LIST))->text());
        self::assertStringContainsString($name, self::boxRow('Testkonto', $this->client->request('GET', '/'))->text());
    }

    #[Test]
    public function FIN_24_StoredKindsKeepTheirName(): void
    {
        foreach (['bank', 'cash', 'paypal'] as $kind) {
            self::storeAccount('Konto ' . $kind, kind: $kind);
        }

        $page = $this->client->request('GET', self::LIST);
        self::assertResponseStatusCodeSame(200);
        foreach (['bank' => 'Bankkonto', 'cash' => 'Barkasse', 'paypal' => 'PayPal-Konto'] as $kind => $name) {
            self::assertStringContainsString($name, self::listRow('Konto ' . $kind, $page)->text());
        }
        self::assertSame(
            ['Konto bank' => 'bank', 'Konto cash' => 'cash', 'Konto paypal' => 'paypal'],
            self::connection()->fetchAllKeyValue('SELECT name, kind FROM finance__account ORDER BY name'),
            'The stored keys changed.'
        );
    }

    /** @return iterable<string, array{string, bool}> key of the kind, whether it takes a file import */
    public static function importKinds(): iterable
    {
        yield 'ledger yes' => ['ledger', true];
        yield 'bank yes' => ['bank', true];
        yield 'cash no' => ['cash', false];
    }

    #[Test]
    #[DataProvider('importKinds')]
    public function FIN_24_ImportOfferedByKind(string $kind, bool $imports): void
    {
        $account = self::storeAccount('Testkonto', kind: $kind);

        self::assertSame($imports ? 1 : 0, self::importLinks($account, $this->client->request('GET', self::LIST))->count(), 'The import button does not follow the kind.');
        foreach (['/finance/import', '/finance/import?account=' . $account->getId()] as $path) {
            if ($imports) {
                self::assertContains((string) $account->getId(), $this->importChoice($path), $path);
            } else {
                self::assertNotContains((string) $account->getId(), $this->importChoice($path), $path);
            }
        }
    }

    /** @return iterable<string, array{string}> key of the kind */
    public static function identifierKinds(): iterable
    {
        yield 'bank' => ['bank'];
        yield 'cash' => ['cash'];
        yield 'ledger' => ['ledger'];
    }

    #[Test]
    #[DataProvider('identifierKinds')]
    public function FIN_24_IdentifierFieldOfKind(string $kind): void
    {
        $account = self::storeAccount('Testkonto', kind: $kind);

        $page = $this->client->request('GET', self::LIST . '/' . $account->getId());
        self::assertResponseStatusCodeSame(200);
        self::assertIdentifierFieldOf($kind, $page);
        $options = $page->filter('select[name="kind"] option');
        self::assertGreaterThan(0, $options->count(), 'The form offers no kind.');
        $options->each(static function (Crawler $option): void {
            [$label, $help] = self::identifierTexts((string) $option->attr('value'));
            self::assertSame($label, $option->attr('data-identifier-label'), sprintf('The option "%s" does not carry the label of its identifier.', $option->text()));
            self::assertSame($help, $option->attr('data-identifier-help'), sprintf('The option "%s" does not carry the help of its identifier.', $option->text()));
        });

        // A refused save shows the field of the submitted kind again.
        $page = $this->save(self::LIST . '/new', ['name' => 'Neues Konto', 'kind' => $kind, 'area' => (string) self::area()->getId(), 'identifier' => str_repeat('1', 101), 'opening_balance' => '0', 'opening_date' => '01.01.2025']);
        self::assertRefusedAt('identifier', $page);
        self::assertIdentifierFieldOf($kind, $page);
    }

    #[Test]
    public function FIN_25_UnknownKindStaysListed(): void
    {
        $club = self::area();
        $account = self::storeAccount('Kassenbuch Nord', kind: 'ledger', openingCents: 10000);
        self::storeBooking($account, 2500, '2025-03-01', 'Spende Kassenbuch');
        $this->switchLedgerOff();

        $row = self::listRow('Kassenbuch Nord', $this->client->request('GET', self::LIST))->text();
        self::assertStringContainsString(self::UNKNOWN, $row);
        self::assertStringContainsString("125,00\u{A0}€", $row);
        $box = self::boxRow('Kassenbuch Nord', $this->client->request('GET', '/'))->text();
        self::assertStringContainsString(self::UNKNOWN, $box);
        self::assertStringContainsString("125,00\u{A0}€", $box);

        $page = $this->client->request('GET', '/finance', ['filters' => ['account' => (string) $account->getId()]]);
        self::assertResponseStatusCodeSame(200);
        self::assertRows(['Spende Kassenbuch'], $page);

        $reader = self::principal('member:1', [FinanceModule::READ], $club);
        $statement = $this->requestAs($reader, '/finance/statement?' . http_build_query(['year' => '2025', 'areas' => [(int) $club->getId()]]));
        self::assertResponseStatusCodeSame(200);
        $rows = $statement->filter('main table')
            ->reduce(static fn(Crawler $table): bool => str_contains($table->filter('thead')->text(''), 'Anfangsbestand'))
            ->filter('tbody tr')
            ->reduce(static fn(Crawler $row): bool => str_contains($row->text(), 'Kassenbuch Nord'));
        self::assertCount(1, $rows, 'The statement does not show the account once.');
        $cells = $rows->filter('td, th')->each(static fn(Crawler $cell): string => trim(str_replace("\u{2212}", '-', $cell->text())));
        self::assertSame(12500, Euro::parse((string) end($cells))->cents, 'The statement does not end the account at its balance.');
    }

    #[Test]
    public function FIN_25_UnknownKindTakesNoImport(): void
    {
        $account = self::storeAccount('Kassenbuch Nord', kind: 'ledger', identifier: '4711');
        $this->switchLedgerOff();

        self::assertCount(0, self::importLinks($account, $this->client->request('GET', self::LIST)), 'An account of an unknown kind offers an import.');
        foreach (['/finance/import', '/finance/import?account=' . $account->getId()] as $path) {
            self::assertNotContains((string) $account->getId(), $this->importChoice($path), $path);
        }

        self::actAs();
        $refusal = self::importRefusalOf(static fn() => self::service(ImportService::class)->upload((int) $account->getId(), self::importFile("LEDGER-LINES 4711\n2026-03-02;4800;Erika Musterfrau;Spende\n"), 'kassenbuch.txt'));
        self::assertSame(ImportRefusal::NotImportable, $refusal);
        self::assertSame('In dieses Konto kann nichts importiert werden.', self::service(TranslatorInterface::class)->trans('import.refused.' . ImportRefusal::NotImportable->value, [], 'finance'));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));
    }

    #[Test]
    public function FIN_25_UnknownKindBookedAndEdited(): void
    {
        $account = self::storeAccount('Kassenbuch Nord', kind: 'ledger');
        $this->switchLedgerOff();

        $this->save('/finance/bookings/new', ['account' => (string) $account->getId(), 'direction' => 'income', 'amount' => '12,00', 'booked_on' => '05.03.2025', 'counterparty' => 'Erika Musterfrau', 'purpose' => 'Spende']);
        self::assertResponseStatusCodeSame(303);
        self::assertSame($account->getId(), self::stored(Booking::class, [])->getAccount()?->getId());

        $path = self::LIST . '/' . $account->getId();
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        $kind = $page->filter('select[name="kind"]');
        self::assertCount(1, $kind, 'The form has no field of the kind.');
        self::assertNotNull($kind->attr('disabled'), 'The unknown kind can be changed.');
        self::assertSame([self::UNKNOWN], $kind->filter('option')->each(static fn(Crawler $option): string => trim($option->text())));
        self::assertStringContainsString('Kennung', self::identifierRow($page)->filter('label')->text());

        // "AB-12" is no number the module would accept; without the module no check runs.
        $this->save($path, ['name' => 'Kassenbuch Süd', 'identifier' => 'AB-12']);
        self::assertResponseRedirects(self::LIST);
        self::assertSame(
            [['name' => 'Kassenbuch Süd', 'kind' => 'ledger', 'identifier' => 'AB-12']],
            self::connection()->fetchAllAssociative('SELECT name, kind, identifier FROM finance__account')
        );
    }

    /** Switches the module "ledger" off; its rows stay, and the administrator stays logged in. */
    private function switchLedgerOff(): void
    {
        self::install(on: ['finance'], off: ['ledger']);
        $this->client = self::createClient();
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
    }

    /** @return list<string> the names of the kinds the form of a new account offers, in their order */
    private function offeredKinds(): array
    {
        $page = $this->client->request('GET', self::LIST . '/new');
        self::assertResponseStatusCodeSame(200);

        return $page->filter('select[name="kind"] option')
            ->reduce(static fn(Crawler $option): bool => $option->attr('value') !== '')
            ->each(static fn(Crawler $option): string => trim($option->text()));
    }

    /** @return list<string> the values of the account choice of the import page */
    private function importChoice(string $path): array
    {
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200, $path);

        return $page->filter('form select option, form input[type="radio"], form input[type="hidden"]')->each(static fn(Crawler $field): string => (string) $field->attr('value'));
    }

    /** The links of the account's row in the list that lead to an import into it. */
    private static function importLinks(Account $account, Crawler $page): Crawler
    {
        return self::listRow($account->getName(), $page)->filter('a')->reduce(static function (Crawler $link) use ($account): bool {
            $href = (string) $link->attr('href');
            parse_str((string) parse_url($href, PHP_URL_QUERY), $query);

            return parse_url($href, PHP_URL_PATH) === '/finance/import' && ($query['account'] ?? null) === (string) $account->getId();
        });
    }

    /** The only row of the balances box on the dashboard with this text. */
    private static function boxRow(string $text, Crawler $page): Crawler
    {
        self::assertResponseStatusCodeSame(200);
        $rows = $page->filter(self::BOX . ' [data-account]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $text));
        self::assertCount(1, $rows, sprintf('The box of the balances does not show "%s" once.', $text));

        return $rows;
    }

    /** The form row of the identifier field. */
    private static function identifierRow(Crawler $page): Crawler
    {
        $input = $page->filter('[name="identifier"]');
        self::assertCount(1, $input, 'The form has no field "identifier".');
        $row = $input->closest('.mb-3');
        self::assertNotNull($row, 'The field "identifier" stands in no form row.');

        return $row;
    }

    /** The identifier field shows the label and the help of the kind. */
    private static function assertIdentifierFieldOf(string $kind, Crawler $page): void
    {
        [$label, $help] = self::identifierTexts($kind);
        $row = self::identifierRow($page);
        self::assertStringContainsString($label, $row->filter('label')->text(), 'The identifier field does not carry the label of the kind.');
        self::assertStringContainsString($help, $row->filter('.form-text')->text(), 'The identifier field does not carry the help of the kind.');
    }

    /** @return array{string, string} the label and the help of the identifier field of the running kind, translated */
    private static function identifierTexts(string $key): array
    {
        $kind = self::service(AccountKinds::class)->find($key);
        self::assertNotNull($kind, sprintf('No running kind has the key "%s".', $key));
        $translator = self::service(TranslatorInterface::class);

        return [
            $translator->trans($kind->identifierLabel(), [], $kind->translationDomain()),
            $translator->trans($kind->identifierHelp(), [], $kind->translationDomain()),
        ];
    }
}
