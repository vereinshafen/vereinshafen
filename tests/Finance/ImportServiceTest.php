<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Import\ImportRefusal;
use Vereinshafen\Finance\Import\ImportService;
use Vereinshafen\Finance\Intake\Intake;

final class ImportServiceTest extends FinanceTestCase
{
    private const string OWN_IBAN = 'DE89370400440532013000';
    private const string OTHER_IBAN = 'DE02120300000000202051';

    #[Test]
    public function IMP_01_ClosingBalanceCompared(): void
    {
        // The file starts from 1.000,00 € and closes on 2026-03-02 with 1.032,50 € after +48,00, -12,50 and -3,00.
        $account = self::storeAccount(openingCents: 100000, identifier: self::OWN_IBAN);
        self::actAs();
        $imports = self::service(ImportService::class);
        $token = $imports->upload((int) $account->getId(), self::importFile(self::importFixtureContent('camt052-v08-synthetic.xml')), 'umsaetze.xml');

        $preview = $imports->preview($token);
        self::assertNotNull($preview->closing);
        self::assertSame([103250, '2026-03-02'], [$preview->closing->cents, $preview->closing->on->format('Y-m-d')]);
        self::assertSame(103250, $preview->computedAfterCents, 'A complete file ends at its own closing balance.');

        // A booking the file does not contain moves the computed balance away from it.
        self::storeBooking($account, -1000, '2026-03-01', 'Barabhebung');
        self::assertSame(102250, $imports->preview($token)->computedAfterCents);

        $intake = self::stored(Intake::class, ['id' => $imports->commit($token)]);
        self::assertSame(103250, $intake->getClosingBalanceCents());
        self::assertSame('2026-03-02', $intake->getClosingDate()?->format('Y-m-d'));
    }

    #[Test]
    public function IMP_05_IdentifierTakenOver(): void
    {
        $account = self::storeAccount();
        self::actAs();
        $imports = self::service(ImportService::class);

        $imports->commit($imports->upload((int) $account->getId(), self::importFile(self::importFixtureContent('camt052-v08-synthetic.xml')), 'umsaetze.xml'));

        self::assertSame(self::OWN_IBAN, self::stored(Account::class, ['id' => $account->getId()])->getIdentifier());
        $foreign = self::importFile(self::importFixtureContent('camt053-v08-synthetic.xml', [self::OWN_IBAN => self::OTHER_IBAN]));
        self::actAs();
        self::assertSame(ImportRefusal::OtherAccount, self::importRefusalOf(static fn() => self::service(ImportService::class)->upload((int) $account->getId(), $foreign, 'umsaetze-2.xml')));
    }

    #[Test]
    public function IMP_14_CashBoxRefused(): void
    {
        $cash = self::storeAccount('Barkasse', kind: AccountKind::Cash, identifier: self::OWN_IBAN);
        self::actAs();
        $file = self::importFile(self::importFixtureContent('camt052-v08-synthetic.xml'));

        self::assertSame(ImportRefusal::NotImportable, self::importRefusalOf(static fn() => self::service(ImportService::class)->upload((int) $cash->getId(), $file, 'umsaetze.xml')));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
        self::assertStorageHolds();
    }
}
