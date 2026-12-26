<?php

namespace Vereinshafen\Core\Tests\Finance;

use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Import\ImportRefusal;
use Vereinshafen\Finance\Import\ImportService;
use Vereinshafen\Finance\Intake\BookingIntake;
use Vereinshafen\Finance\Intake\Intake;
use Vereinshafen\Finance\Intake\IntakePreview;

final class ImportServiceTest extends FinanceTestCase
{
    private const string OWN_IBAN = 'DE89370400440532013000';
    private const string OTHER_IBAN = 'DE02120300000000202051';
    private const string OWN_AREA = 'Verein';
    private const string OTHER_AREA = 'Sommerfest';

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
        $cash = self::storeAccount('Barkasse', kind: AccountKinds::CASH, identifier: self::OWN_IBAN);
        self::actAs();
        $file = self::importFile(self::importFixtureContent('camt052-v08-synthetic.xml'));

        self::assertSame(ImportRefusal::NotImportable, self::importRefusalOf(static fn() => self::service(ImportService::class)->upload((int) $cash->getId(), $file, 'umsaetze.xml')));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
        self::assertStorageHolds();
    }

    /**
     * Each case: the step under test given the id of the account, and whether an upload of "buchhalter" waits for it,
     * made while the account was still in the other area.
     *
     * @return iterable<string, array{Closure(int, ?string): mixed, bool}>
     */
    public static function importSteps(): iterable
    {
        yield 'ImportService upload' => [static fn(int $account, ?string $token): mixed => self::service(ImportService::class)->upload($account, self::importFile(self::importFixtureContent('camt052-v08-synthetic.xml')), 'umsaetze.xml'), false];
        yield 'ImportService commit' => [static fn(int $account, ?string $token): mixed => self::service(ImportService::class)->commit((string) $token), true];
        yield 'BookingIntake commit' => [static fn(int $account, ?string $token): mixed => self::service(BookingIntake::class)->commit($account, 'test', 'umsaetze.csv', new IntakePreview([self::incoming('ref:A')], [], []), null), false];
    }

    /** @param Closure(int, ?string): mixed $step */
    #[Test]
    #[DataProvider('importSteps')]
    public function SEC_27_Rights(Closure $step, bool $waitingUpload): void
    {
        $container = self::getContainer();
        $account = ActsAs::bySystem($container, static fn(): int => (int) self::storeAccount('Girokonto', self::area($waitingUpload ? self::OTHER_AREA : self::OWN_AREA), identifier: self::OWN_IBAN)->getId());
        $token = null;
        ActsAs::account($container, 'buchhalter', [FinanceModule::BOOK], self::area(self::OTHER_AREA));
        if ($waitingUpload) {
            $token = self::service(ImportService::class)->upload($account, self::importFile(self::importFixtureContent('camt052-v08-synthetic.xml')), 'umsaetze.xml');
            // The account moves into the area "buchhalter" may not book in.
            ActsAs::bySystem($container, static function () use ($account): void {
                $stored = self::stored(Account::class, ['id' => $account]);
                $stored->update($stored->getName(), $stored->getKind(), self::area(self::OWN_AREA), $stored->getOpeningBalanceCents(), $stored->getOpeningDate());
                self::store($stored);
            });
        }
        $before = self::importState();

        $refusal = null;
        try {
            $step($account, $token);
        } catch (AccessDeniedException|InvalidArgumentException $exception) {
            // ImportService::commit asks preview() first, which answers an upload the principal may not book like an unknown one (SEC-19).
            $refusal = $exception;
        } finally {
            self::resetEntityManager();
        }
        self::assertTrue($refusal instanceof AccessDeniedException || ($waitingUpload && $refusal instanceof InvalidArgumentException), 'An account holding finance.book in another area only was not refused: ' . get_debug_type($refusal));
        self::assertSame($before, self::importState(), 'The refused step left an intake, a booking or a waiting upload.');

        ActsAs::account($container, 'buchhalter', [FinanceModule::READ, FinanceModule::BOOK], self::area(self::OWN_AREA));
        $step($account, $token);
        self::assertNotSame($before, self::importState(), 'An account holding finance.book in the area of the account was not served.');
    }

    /** @return array{array<string, list<array<string, mixed>>>, list<string>} the bookings and intakes, and the folders of the uploads that wait */
    private static function importState(): array
    {
        return [self::bookingsState(), glob(self::dataDir() . '/import/*') ?: []];
    }
}
