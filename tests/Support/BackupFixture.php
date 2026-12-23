<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use FilesystemIterator;
use PHPUnit\Framework\Assert;
use Psr\Cache\CacheItemPoolInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\MassMail\Mailing;
use Vereinshafen\MassMail\RecipientSelection;

/**
 * Base of the backup tests: the modules "members", "finance" and
 * "mass_mail" run, and fill() puts data of every kind into the installation.
 *
 * The static readers inspect an archive the way an operator does, with the
 * tar of the system, and need no installation; any test may call them.
 */
abstract class BackupFixture extends FinanceTestCase
{
    /** The id of the copied module fill() adds, switched off, to modules.json. */
    public const string COPIED_MODULE = 'hafenfest';

    /** The member fill() stores, who also has a queued mail. */
    public const string MEMBER_EMAIL = 'erika@example.org';

    private const int TAR_SECONDS = 30;

    /** Whether public/assets existed before the test; a restore compiles the assets into it (its step "assets"). */
    private bool $assetsBefore = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assetsBefore = is_dir(self::publicAssets());
    }

    /** Removes the assets a restore of the test compiled, so no later test sees a compiled asset map of other modules. */
    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            if (!$this->assetsBefore) {
                (new Filesystem())->remove(self::publicAssets());
            }
        }
    }

    protected static function modules(): array
    {
        return ['members', 'finance', 'mass_mail'];
    }

    /**
     * Fills the installation: a member, a split booking with a receipt, a
     * transfer whose two bookings refer to each other, a mailing, a queued
     * mail with its message, and a copied module in modules.json. The
     * starter categories of the finances are there from the migration.
     *
     * Writing modules.json shuts the kernel down: create a new client
     * afterwards for requests.
     *
     * @return array<string, string> the files it left in the data directory, path relative to it => content
     */
    protected static function fill(): array
    {
        $input = self::input('Erika', 'Musterfrau', self::storeStatus('Aktiv'), self::storeRank('Erwachsene'));
        $input->email = self::MEMBER_EMAIL;
        self::storeMember($input);

        $account = self::storeAccount('Girokonto', openingCents: 150000);
        $cash = self::storeAccount('Kasse');
        $fees = self::storeCategory('Hafengebühr', CategoryKind::Income);
        $party = self::storeCategory('Sommerfest', CategoryKind::Income, 51);
        $split = self::storeBooking($account, 9000, '2025-03-14', 'Hafengebühr und Fest', 'Erika Musterfrau', [
            [self::area(), $fees, 6000],
            [self::area(), $party, 3000],
        ]);
        $receipt = self::storeReceipt($split, 'Quittung.pdf');

        $out = self::storeBooking($account, -2000, '2025-04-01', 'Wechselgeld', kind: BookingKind::Transfer);
        $in = self::storeBooking($cash, 2000, '2025-04-01', 'Wechselgeld', kind: BookingKind::Transfer);
        $out->setPartner($in);
        $in->setPartner($out);
        self::service(EntityManagerInterface::class)->flush();

        self::store(new Mailing('Sommerfest', 'Moin!', new RecipientSelection(true), AdminFixture::EMAIL));
        self::service(MailService::class)->send(new MailAddress(self::MEMBER_EMAIL, 'Erika Musterfrau'), 'Beitrag', 'Moin Erika!');

        $receiptPath = sprintf('files/%s/%s', $receipt->getFile()->getOwner(), $receipt->getFile()->getStoredName());

        $module = self::writePackage(self::COPIED_MODULE);
        self::writeState(self::readState()->with(self::entry($module, false)));

        $files = [
            $receiptPath => self::receiptContent(),
            'modules.json' => (string) file_get_contents(self::dataDir() . '/modules.json'),
        ];
        foreach (self::filesIn($module->path) as $path => $content) {
            if ($content !== null) {
                $files['modules/' . basename($module->path) . '/' . $path] = $content;
            }
        }

        return $files;
    }

    /**
     * Replaces the installation of the test by a fresh one: a new data
     * directory, the modules migrated, no rows but those of the migrations
     * and no administrator. A test's own setUp() and tearDown() do not run.
     */
    protected function freshInstallation(): void
    {
        parent::tearDown();
        parent::setUp();
        $this->client->restart();
        self::removeAdministrator();
    }

    /** Brings the installation into the state before the setup, sends its first page and skips the second; it must lead to the login. */
    protected function runSetup(): void
    {
        $page = $this->sendFirstPage();
        $this->client->submit($page->selectButton('Überspringen')->form());
        self::assertResponseRedirects('/login', 303);
    }

    /**
     * Brings the installation into the state before the setup, fills the
     * first page of the setup (club and administrator) and follows it to the
     * second page "Erstes Mitglied", which it returns.
     */
    protected function sendFirstPage(): Crawler
    {
        self::removeAdministrator();
        $this->client->restart();
        $page = $this->client->request('GET', '/setup');
        self::assertResponseStatusCodeSame(200);
        $form = $page->filter('input[type="password"]')->closest('form');
        self::assertNotNull($form, 'The page has no setup form.');
        $this->client->submit($form->form(), [
            'club_name' => 'TSV Hafenstadt 1898 e. V.',
            'email' => AdminFixture::EMAIL,
            'password[first]' => AdminFixture::PASSWORD,
            'password[second]' => AdminFixture::PASSWORD,
        ]);
        self::assertResponseRedirects('/setup', 303, 'The first page of the setup does not lead to the second.');
        $page = $this->client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $page->selectButton('Überspringen'), 'The second page of the setup has no button "Überspringen".');

        return $page;
    }

    /** Removes the administrator, also from what the application remembers in its cache (see AdminFixture::withoutAdmin()). */
    protected static function removeAdministrator(): void
    {
        $entityManager = self::service(EntityManagerInterface::class);
        foreach ($entityManager->getRepository(Admin::class)->findAll() as $admin) {
            $entityManager->remove($admin);
        }
        $entityManager->flush();
        $entityManager->clear();
        $cache = self::getContainer()->get('cache.app');
        Assert::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->clear();
    }

    /** @return list<string> every table in the database, the version tables included */
    protected static function tables(): array
    {
        $connection = self::connection();
        // The filter of the application hides the version tables.
        $filter = $connection->getConfiguration()->getSchemaAssetsFilter();
        $connection->getConfiguration()->setSchemaAssetsFilter(static fn(): bool => true);
        try {
            return $connection->createSchemaManager()->listTableNames();
        } finally {
            $connection->getConfiguration()->setSchemaAssetsFilter($filter);
        }
    }

    /**
     * Every row of every table but the lock table, each row as JSON with
     * sorted columns, the rows of a table sorted.
     *
     * @return array<string, list<string>>
     */
    protected static function snapshot(): array
    {
        $tables = self::tables();
        sort($tables);

        $snapshot = [];
        foreach ($tables as $table) {
            if ($table === 'core__lock') {
                continue;
            }
            $rows = array_map(static function (array $row): string {
                ksort($row);

                return json_encode(array_map(static fn(mixed $value): mixed => is_scalar($value) ? (string) $value : $value, $row), JSON_THROW_ON_ERROR);
            }, self::connection()->fetchAllAssociative('SELECT * FROM ' . $table));
            sort($rows);
            $snapshot[$table] = $rows;
        }

        return $snapshot;
    }

    /**
     * Extracts the archive with `tar -xzf`, which must succeed.
     *
     * @return array<string, string|null> path => content, null for a folder; sorted by path
     */
    public static function entries(string $archive): array
    {
        $target = sys_get_temp_dir() . '/vereinshafen-extract-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($target);
        try {
            self::tar(['-xzf', $archive, '-C', $target]);

            return self::filesIn($target);
        } finally {
            (new Filesystem())->remove($target);
        }
    }

    /** @return list<string> the names of the entries in the order of the archive, as `tar -tzf` lists them */
    public static function names(string $archive): array
    {
        return array_values(array_filter(explode("\n", self::tar(['-tzf', $archive])), static fn(string $name): bool => $name !== ''));
    }

    /**
     * Decompresses the gzip members one by one.
     *
     * @return list<int> the bytes of tar data in each member, in order
     */
    public static function memberSizes(string $archive): array
    {
        $bytes = (string) file_get_contents($archive);
        $sizes = [];
        $offset = 0;
        while ($offset < strlen($bytes)) {
            $context = inflate_init(ZLIB_ENCODING_GZIP);
            Assert::assertNotFalse($context);
            $data = @inflate_add($context, substr($bytes, $offset), ZLIB_FINISH);
            Assert::assertNotFalse($data, sprintf('No gzip member starts at byte %d.', $offset));
            Assert::assertSame(ZLIB_STREAM_END, inflate_get_status($context), sprintf('The gzip member at byte %d is not complete.', $offset));
            $read = inflate_get_read_len($context);
            Assert::assertGreaterThan(0, $read);
            $sizes[] = strlen($data);
            $offset += $read;
        }

        return $sizes;
    }

    /**
     * The rows of db/<table>.jsonl in an extracted archive.
     *
     * @param array<string, string|null> $entries as entries() returns them
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(array $entries, string $table): array
    {
        $content = $entries['db/' . $table . '.jsonl'] ?? null;
        Assert::assertNotNull($content, sprintf('The archive has no db/%s.jsonl.', $table));
        $rows = [];
        foreach (explode("\n", $content) as $line) {
            if ($line !== '') {
                $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                Assert::assertIsArray($row);
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return array<string, string|null> path relative to $folder => content, null for a folder; sorted by path */
    private static function filesIn(string $folder): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            $path = substr($file->getPathname(), strlen($folder) + 1);
            $files[$path] = $file->isDir() ? null : (string) file_get_contents($file->getPathname());
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /** @param list<string> $arguments */
    private static function tar(array $arguments): string
    {
        $process = new Process(['tar', ...$arguments]);
        $process->setTimeout(self::TAR_SECONDS);
        $process->run();
        Assert::assertTrue($process->isSuccessful(), 'tar cannot read the archive: ' . $process->getErrorOutput());

        return $process->getOutput();
    }

    private static function publicAssets(): string
    {
        return dirname(__DIR__, 2) . '/public/assets';
    }
}
