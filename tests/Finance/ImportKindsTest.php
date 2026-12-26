<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Import\ImportRefusal;
use Vereinshafen\Finance\Import\ImportService;

final class ImportKindsTest extends FinanceTestCase
{
    private const string LEDGER_FILE = "LEDGER-LINES 4711\n2026-03-02;4800;Erika Musterfrau;Spende\n2026-03-03;-1250;Muster Hosting GmbH;Webspace\n";

    /** The fixture module adds the kind "ledger" and its format "ledger_lines". */
    protected static function modules(): array
    {
        return ['finance', 'ledger'];
    }

    /** @return iterable<string, array{string, string|null, string, ImportRefusal|null}> kind key and identifier of the account, the file (a fixture of tests/Fixtures/import/ or "ledger"), the refusal */
    public static function fits(): iterable
    {
        yield 'ledger file into a ledger account' => ['ledger', '4711', 'ledger', null];
        yield 'ledger file into a bank account' => ['bank', null, 'ledger', ImportRefusal::WrongKind];
        yield 'camt file into a ledger account' => ['ledger', null, 'camt052-v08-synthetic.xml', ImportRefusal::WrongKind];
    }

    #[Test]
    #[DataProvider('fits')]
    public function IMP_15_FormatFitsKind(string $kind, ?string $identifier, string $file, ?ImportRefusal $expected): void
    {
        $account = self::storeAccount('Testkonto', kind: $kind, identifier: $identifier);
        self::actAs();
        $imports = self::service(ImportService::class);
        $content = $file === 'ledger' ? self::LEDGER_FILE : self::importFixtureContent($file);
        $path = self::importFile($content);

        $token = null;
        $refusal = self::importRefusalOf(static function () use ($imports, $account, $path, $file, &$token): void {
            $token = $imports->upload((int) $account->getId(), $path, $file === 'ledger' ? 'kassenbuch.txt' : $file);
        });

        self::assertSame($expected, $refusal);
        if ($expected !== null) {
            self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
            self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));

            return;
        }
        self::assertIsString($token);
        $imports->commit($token);
        self::assertSame(['Spende', 'Webspace'], self::connection()->fetchFirstColumn('SELECT purpose FROM finance__booking WHERE account_id = ? ORDER BY booked_on', [$account->getId()]));
    }

    #[Test]
    public function IMP_15_KindWithoutImportRefused(): void
    {
        $bank = self::storeAccount();
        $cash = self::storeAccount('Barkasse', kind: 'cash');
        $content = self::importFixtureContent('camt052-v08-synthetic.xml');
        self::actAs();

        $refusal = self::importRefusalOf(static fn() => self::service(ImportService::class)->upload((int) $cash->getId(), self::importFile($content), 'umsaetze.xml'));
        self::assertSame(ImportRefusal::NotImportable, $refusal);

        // The page: the form of the bank account, sent with the cash box as a forged request would.
        [$page] = $this->sendImportForm($bank, 'umsaetze.xml', $content, $cash);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('In dieses Konto kann nichts importiert werden.', $page->filter('main')->text());

        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));
        self::assertStorageHolds();
    }
}
