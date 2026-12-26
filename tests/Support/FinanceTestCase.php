<?php

namespace Vereinshafen\Core\Tests\Support;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingPart;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingRefusedException;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\Category\TaxSphere;
use Vereinshafen\Finance\Import\ImportRefusal;
use Vereinshafen\Finance\Import\ImportRefusedException;
use Vereinshafen\Finance\Intake\IncomingBooking;
use Vereinshafen\Finance\Intake\IncomingPart;
use Vereinshafen\Finance\Intake\Intake;
use Vereinshafen\Finance\Log\LogEntry;
use Vereinshafen\Finance\Receipt\Receipt;
use Vereinshafen\Finance\Year\ClosedYear;
use ZipArchive;

/**
 * Base of the tests of the module "finance", which runs alone; the starter
 * list of categories is there. Accounts, categories, bookings, intakes,
 * receipts and closed years are written through the entities, not the services.
 */
abstract class FinanceTestCase extends MembersTestCase
{
    /** The day the accounts of the tests begin; their bookings count from it. */
    protected const string OPENED = '2025-01-01';

    protected static function modules(): array
    {
        return ['finance'];
    }

    /** The area with this name, created when it is not there yet. */
    protected static function area(string $name = 'Verein'): Area
    {
        $area = self::service(EntityManagerInterface::class)->getRepository(Area::class)->findOneBy(['name' => $name]);

        return $area ?? AccessFixture::area(self::getContainer(), $name);
    }

    /**
     * @param Area|null   $area       null: "Verein"
     * @param string|null $identifier the IBAN or PayPal address as it is written, null: none
     */
    protected static function storeAccount(string $name = 'Girokonto', ?Area $area = null, AccountKind|string $kind = AccountKind::Bank, int $openingCents = 0, string $openedOn = self::OPENED, ?string $identifier = null): Account
    {
        $account = new Account($name, is_string($kind) ? AccountKind::from($kind) : $kind, self::current($area ?? self::area()), $openingCents, new DateTimeImmutable($openedOn));
        if ($identifier !== null) {
            $account->setIdentifier($identifier);
        }

        return self::store($account);
    }

    /**
     * The name must not be one of the starter list; the position puts it behind that list.
     *
     * @param bool $noReceipts whether its bookings need no receipt
     */
    protected static function storeCategory(string $name, CategoryKind $kind = CategoryKind::Expense, int $position = 50, ?TaxSphere $sphere = null, bool $noReceipts = false): Category
    {
        return self::store(new Category($name, $kind, $position, $sphere, $noReceipts));
    }

    /**
     * @param Account|null                          $account null only for an area transfer, which needs $parts
     * @param int                                   $cents   signed, an expense is negative
     * @param list<array{Area, Category|null, int}> $parts   area, category and signed cents; empty: one part with the area of the account
     */
    protected static function storeBooking(
        ?Account $account,
        int $cents,
        string $bookedOn = '2025-02-01',
        string $purpose = 'Testbuchung',
        string $counterparty = '',
        array $parts = [],
        BookingKind $kind = BookingKind::Regular,
    ): Booking {
        $account = $account === null ? null : self::current($account);
        if ($parts === []) {
            self::assertNotNull($account, 'A booking without an account needs its parts.');
            $parts = [[$account->getArea(), null, $cents]];
        }
        $booking = new Booking($kind, $account, new DateTimeImmutable($bookedOn), $cents, $counterparty, $purpose);
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist($booking);
        $stored = [];
        foreach ($parts as [$area, $category, $partCents]) {
            $part = new BookingPart($booking, self::current($area), $category === null ? null : self::current($category), $partCents);
            $entityManager->persist($part);
            $stored[] = $part;
        }
        $booking->replaceParts($stored);

        return self::store($booking);
    }

    /** An import into the account; without $closingCents it states no closing balance. */
    protected static function storeIntake(Account $account, ?int $closingCents = null, ?string $closingOn = null): Intake
    {
        return self::store(new Intake(
            self::current($account),
            'test',
            'umsaetze.xml',
            AdminFixture::EMAIL,
            $closingCents,
            $closingOn === null ? null : new DateTimeImmutable($closingOn)
        ));
    }

    /**
     * A booking as an import source delivers it.
     *
     * @param list<IncomingPart> $parts empty: one part with the full amount
     */
    protected static function incoming(string $externalId, int $cents = 4800, string $bookedOn = '2026-03-02', array $parts = [], string $counterparty = 'Erika Musterfrau', string $purpose = 'Mitgliedsbeitrag'): IncomingBooking
    {
        return new IncomingBooking($externalId, new DateTimeImmutable($bookedOn), null, $cents, $counterparty, '', $purpose, $parts);
    }

    /** A booking imported into the account with this external id, with one part in the area of the account; without $intake in an intake of its own. */
    protected static function storeImportedBooking(Account $account, string $externalId, int $cents = 4800, string $bookedOn = '2026-03-02', ?Intake $intake = null): Booking
    {
        $account = self::current($account);
        $intake ??= self::storeIntake($account);
        $booking = Booking::imported($account, self::incoming($externalId, $cents, $bookedOn), $intake);
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->persist($booking);
        $part = new BookingPart($booking, $account->getArea(), null, $cents);
        $entityManager->persist($part);
        $booking->replaceParts([$part]);

        return self::store($booking);
    }

    /** The path of a file of tests/Fixtures/import/. */
    protected static function importFixture(string $file): string
    {
        return dirname(__DIR__) . '/Fixtures/import/' . $file;
    }

    /**
     * The content of a file of tests/Fixtures/import/, with these texts replaced,
     * e.g. ['DE89370400440532013000' => 'DE02120300000000202051'] for another account.
     *
     * @param array<string, string> $replacements
     */
    protected static function importFixtureContent(string $file, array $replacements = []): string
    {
        return strtr((string) file_get_contents(self::importFixture($file)), $replacements);
    }

    /** A file with this content in the data directory of the test; returns its path. */
    protected static function importFile(string $content): string
    {
        $path = self::dataDir() . '/import-' . bin2hex(random_bytes(6));
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * A ZIP in the data directory of the test with these entries in this order; returns its path.
     *
     * @param array<string, string> $entries name => content
     */
    protected static function zipOf(array $entries): string
    {
        $path = self::dataDir() . '/import-' . bin2hex(random_bytes(6)) . '.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL));
        foreach ($entries as $name => $content) {
            self::assertTrue($zip->addFromString($name, $content));
        }
        self::assertTrue($zip->close());

        return $path;
    }

    /**
     * Makes the call and returns why the import was refused, null when it was not.
     *
     * @param callable(): mixed $call
     */
    protected static function importRefusalOf(callable $call): ?ImportRefusal
    {
        try {
            $call();
        } catch (ImportRefusedException $exception) {
            return $exception->refusal;
        }

        return null;
    }

    /** The smallest file of this format that is recognised by its content: "pdf", "jpg", "png", "webp", "heic" or "heif". */
    protected static function receiptContent(string $format = 'pdf'): string
    {
        if ($format === 'pdf') {
            return "%PDF-1.4\n%%EOF\n";
        }
        if ($format === 'heic' || $format === 'heif') {
            $brand = $format === 'heic' ? 'heic' : 'mif1';

            return "\0\0\0\x18ftyp" . $brand . "\0\0\0\0mif1heic";
        }

        $image = imagecreatetruecolor(1, 1);
        ob_start();
        match ($format) {
            'jpg' => imagejpeg($image),
            'png' => imagepng($image),
            default => imagewebp($image),
        };

        return (string) ob_get_clean();
    }

    /** A receipt of the booking with its file in the storage; without $content it is a PDF. */
    protected static function storeReceipt(Booking $booking, string $name = 'Quittung.pdf', ?string $content = null): Receipt
    {
        $file = self::service(FileStorage::class)->store('finance', self::upload($name, $content ?? self::receiptContent()));

        return self::store(new Receipt(self::current($booking), $file));
    }

    /** Sets the mark "no receipt needed" on the stored booking. */
    protected static function markNoReceipt(Booking $booking): Booking
    {
        $booking = self::current($booking);
        $booking->setNoReceipt(true);

        return self::store($booking);
    }

    /** @param string $closedBy the key of an account, e.g. of a principal() */
    protected static function closeYear(int $year = 2025, string $closedBy = 'admin'): ClosedYear
    {
        return self::store(new ClosedYear($year, $closedBy));
    }

    /** The first day of the current year, which cannot be closed yet. */
    protected static function openDay(): DateTimeImmutable
    {
        return new DateTimeImmutable(BalanceService::today()->format('Y-01-01'));
    }

    /** @return list<LogEntry> the change log of all bookings as it is in the database now, oldest first */
    protected static function logEntries(): array
    {
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository(LogEntry::class)->findBy([], ['id' => 'ASC']);
    }

    /**
     * Bookings, parts, change log, receipts, intakes and stored files as they are in the database,
     * each table as its rows by id; compare it before and after a refused call.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    protected static function bookingsState(): array
    {
        $state = [];
        foreach (['finance__booking', 'finance__booking_part', 'finance__booking_log', 'finance__receipt', 'finance__intake', 'core__file'] as $table) {
            $state[$table] = self::connection()->fetchAllAssociative(sprintf('SELECT * FROM %s ORDER BY id', $table));
        }

        return $state;
    }

    /** After a refusal, which may leave the entity manager closed: the next call of a service starts with a new one. */
    protected static function resetEntityManager(): void
    {
        $doctrine = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $doctrine->resetManager();
    }

    /**
     * An account that holds these rights in each of the areas, without an area everywhere.
     * Another call with the same key adds other rights to it.
     *
     * @param non-empty-string $key
     * @param list<string>     $rights
     */
    protected static function principal(string $key, array $rights, Area ...$areas): TestPrincipal
    {
        $container = self::getContainer();
        $role = AccessFixture::role($container, $key . ' ' . implode(' ', $rights), $rights);
        foreach ($areas === [] ? [null] : $areas as $area) {
            AccessFixture::grant($container, $role, $key, $area === null ? null : self::current($area));
        }

        return new TestPrincipal($key);
    }

    /**
     * Calls of services are made by this account from now on, null: by the
     * administrator. Holds until the next request.
     */
    protected static function actAs(?TestPrincipal $principal = null): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $user = $principal ?? self::stored(Admin::class, ['email' => AdminFixture::EMAIL]);
        $tokens->setToken(new UsernamePasswordToken($user, AdminFixture::FIREWALL, $user->getRoles()));
    }

    /**
     * Makes the call and returns why it was refused, null when it was not.
     * Read only afterwards: a refusal may leave the entity manager closed.
     *
     * @param callable(): mixed $call
     */
    protected static function refusalOf(callable $call): ?BookingRefusal
    {
        try {
            $call();
        } catch (BookingRefusedException $exception) {
            return $exception->reason;
        }

        return null;
    }

    /**
     * The call is refused with InputRefusedException at the field and no other, with these texts
     * (as the form shows them, e.g. from formErrors()). Afterwards the entity manager is a new one.
     *
     * @param list<string>      $texts
     * @param callable(): mixed $call
     */
    protected static function assertRefusedLikeForm(string $field, array $texts, callable $call): void
    {
        $refusal = null;
        try {
            $call();
        } catch (InputRefusedException $caught) {
            $refusal = $caught;
        } finally {
            self::resetEntityManager();
        }
        self::assertNotNull($refusal, sprintf('The service took input the form refuses at "%s".', $field));
        self::assertSame([$field], array_keys($refusal->fields), 'The refusal is not at the field.');
        $rules = self::service(InputRules::class);
        self::assertEqualsCanonicalizing($texts, array_map($rules->text(...), $refusal->of($field)), 'The refusal does not carry the texts of the form.');
    }

    /**
     * Sends one request as this account.
     *
     * @param array<string, mixed> $values the fields of a form
     */
    protected function requestAs(TestPrincipal $principal, string $path, string $method = 'GET', array $values = []): Crawler
    {
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $principal->during($this->client, fn() => $this->client->request($method, $path, $values));

        return $this->client->getCrawler();
    }

    /** The only row of the list on the page with this text. */
    protected static function listRow(string $text, Crawler $page): Crawler
    {
        $rows = $page->filter('[data-list-row]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $text));
        self::assertCount(1, $rows, sprintf('The list does not show "%s" once.', $text));

        return $rows;
    }

    /** The link leads to the list of bookings, filtered by this account and nothing else. */
    protected static function assertLeadsToBookingsOf(Account $account, Crawler $link): void
    {
        self::assertCount(1, $link, 'There is not exactly one link.');
        $url = parse_url((string) $link->attr('href'));
        self::assertIsArray($url);
        self::assertSame('/finance', $url['path'] ?? null);
        parse_str($url['query'] ?? '', $query);
        self::assertSame(['filters' => ['account' => (string) $account->getId()]], $query);
    }

    /**
     * The same entity in the entity manager of now: the given one may come
     * from before a request, which has an entity manager of its own.
     *
     * @template T of Account|Area|Booking|Category
     *
     * @param T $entity
     *
     * @return T
     */
    private static function current(object $entity): object
    {
        $found = self::service(EntityManagerInterface::class)->find($entity::class, $entity->getId());
        self::assertInstanceOf($entity::class, $found);

        return $found;
    }

    /**
     * Sends the upload form, preselected with the account, with this file.
     * With $forced every value of the form that names the account names this one instead, as a forged request would.
     *
     * @return array{Crawler, string} the answer and the name of the file field
     */
    protected function sendImportForm(Account $account, string $name, string $content, ?Account $forced = null): array
    {
        $page = $this->client->request('GET', '/finance/import?account=' . $account->getId());
        self::assertResponseStatusCodeSame(200);
        $form = $page->filter('form')->reduce(static fn(Crawler $form): bool => $form->filter('input[type="file"]')->count() === 1);
        self::assertCount(1, $form, 'The page has not exactly one form with a file field.');
        $field = (string) $form->filter('input[type="file"]')->attr('name');
        $form = $form->form();
        $values = $form->getPhpValues();
        if ($forced !== null) {
            $replaced = 0;
            array_walk_recursive($values, static function (mixed &$value) use ($account, $forced, &$replaced): void {
                if ($value === (string) $account->getId()) {
                    $value = (string) $forced->getId();
                    ++$replaced;
                }
            });
            self::assertGreaterThan(0, $replaced, 'The form names the account nowhere.');
        }

        $upload = self::upload($name, $content);
        parse_str(rawurlencode($field) . '=0', $files);
        array_walk_recursive($files, static function (mixed &$value) use ($upload): void {
            $value = $upload;
        });

        return [$this->client->request($form->getMethod(), $form->getUri(), $values, $files), $field];
    }
}
