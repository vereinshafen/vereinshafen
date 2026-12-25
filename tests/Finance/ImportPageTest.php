<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Import\ImportService;

final class ImportPageTest extends FinanceTestCase
{
    private const string OWN_IBAN = 'DE89370400440532013000';
    private const string OTHER_IBAN = 'DE02120300000000202051';

    #[Test]
    public function IMP_04_PreviewPage(): void
    {
        $account = self::storeAccount(identifier: self::OWN_IBAN);
        // Known: the first entry of the synthetic report, "Erika Musterfrau".
        self::storeImportedBooking($account, 'ref:SYNTHREF0000000000000001', 4800, '2026-03-02');
        // Three readable entries of the first file, two of the second file and three it cannot read: 4 new, 1 known, 3 unreadable.
        $content = file_get_contents(self::zipOf([
            'umsaetze-1.xml' => self::importFixtureContent('camt052-v08-synthetic.xml'),
            'umsaetze-2.xml' => self::importFixtureContent('camt052-v08-unreadable-entries.xml'),
        ]));
        self::assertIsString($content);

        $preview = $this->uploadAndFollow($account, 'umsaetze.zip', $content);
        $previewPath = (string) parse_url($this->client->getRequest()->getUri(), PHP_URL_PATH);
        self::assertMatchesRegularExpression('#^/finance/import/[0-9a-f]{32}$#', $previewPath);

        $text = $preview->filter('main')->text();
        self::assertMatchesRegularExpression('/(?<!\d)4 neue Buchung/', $text);
        self::assertMatchesRegularExpression('/(?<!\d)1 bereits bekannt/', $text);
        self::assertMatchesRegularExpression('/(?<!\d)3 nicht lesbar/', $text);
        self::assertCount(8, $preview->filter('[data-list-row]'));
        self::assertStringContainsString('Bereits bekannt', self::listRow('Erika Musterfrau', $preview)->text());
        foreach (['Rechnung 2026-03 Webspace', 'Kontoführung 02.2026', 'Anna Beispiel'] as $new) {
            self::assertGreaterThan(0, $preview->filter('[data-list-row]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), $new) && str_contains($row->text(), 'Neu'))->count(), sprintf('"%s" is not shown as new.', $new));
        }
        self::assertCount(3, $preview->filter('[data-list-row]')->reduce(static fn(Crawler $row): bool => str_contains($row->text(), 'Nicht lesbar')));
        $this->assertNothingImported();

        $this->client->submit($preview->selectButton('Abbrechen')->form());
        self::assertResponseStatusCodeSame(303);
        $this->assertNothingImported();
        $this->client->request('GET', $previewPath);
        self::assertResponseStatusCodeSame(404);

        $preview = $this->uploadAndFollow($account, 'umsaetze.zip', $content);
        $this->client->submit($preview->selectButton('Importieren')->form());
        self::assertResponseStatusCodeSame(303);
        self::assertSame(5, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
        self::assertSame(2, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));
    }

    #[Test]
    public function IMP_05_RefusalMessage(): void
    {
        $account = self::storeAccount(identifier: self::OWN_IBAN);

        [$page, $field] = $this->send($account, 'umsaetze.xml', self::importFixtureContent('camt052-v08-synthetic.xml', [self::OWN_IBAN => self::OTHER_IBAN]));

        self::assertRefusedAt($field, $page);
        self::assertNotSame('', trim($page->filter('.invalid-feedback')->text()));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));
        self::assertStorageHolds();
    }

    #[Test]
    public function IMP_14_CashBoxRefusedMessage(): void
    {
        $bank = self::storeAccount(identifier: self::OWN_IBAN);
        $cash = self::storeAccount('Barkasse', kind: AccountKind::Cash);

        [$page] = $this->send($bank, 'umsaetze.xml', self::importFixtureContent('camt052-v08-synthetic.xml'), $cash);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('In dieses Konto kann nichts importiert werden.', $page->filter('main')->text());
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));
        self::assertStorageHolds();
    }

    /** @return array<string, array{string}> */
    public static function previewParts(): array
    {
        return ['page' => ['page'], 'live component' => ['live component']];
    }

    #[Test]
    #[DataProvider('previewParts')]
    public function SEC_19_PreviewFollowsTheBookingRight(string $part): void
    {
        $club = self::area();
        $south = self::area('Süd');
        $account = self::storeAccount(area: $club, identifier: self::OWN_IBAN);
        $container = self::getContainer();
        $key = 'member:1';
        AccessFixture::grant($container, AccessFixture::role($container, 'Lesen', [FinanceModule::READ]), $key, $club);
        $booking = AccessFixture::role($container, 'Buchen', [FinanceModule::BOOK]);
        $clubBooking = AccessFixture::grant($container, $booking, $key, $club);
        AccessFixture::grant($container, $booking, $key, $south);
        $booker = new TestPrincipal($key);

        self::actAs($booker);
        $token = self::service(ImportService::class)->upload((int) $account->getId(), self::importFile(self::importFixtureContent('camt052-v08-synthetic.xml')), 'umsaetze.xml');

        $page = $this->requestAs($booker, '/finance/import/' . $token);
        self::assertResponseStatusCodeSame(200);
        $props = $page->filter('[data-live-name-value="Finance:ImportPreviewList"]')->attr('data-live-props-value');
        self::assertNotNull($props, 'The preview page has no preview list.');
        $this->requestPreview($booker, $part, $token, $props);
        self::assertResponseStatusCodeSame(200, $part . ' before the booking right was lost');

        ActsAs::bySystem($container, fn() => self::service(RoleService::class)->revoke(self::stored(RoleGrant::class, ['id' => $clubBooking->getId()])));

        $this->requestPreview($booker, $part, $token, $props);
        self::assertResponseStatusCodeSame(404, $part . ' after the booking right for the area of the account was lost');
    }

    /** Requests the preview page or the live update of its list as this account. */
    private function requestPreview(TestPrincipal $principal, string $part, string $token, string $props): void
    {
        if ($part === 'page') {
            $this->requestAs($principal, '/finance/import/' . $token);

            return;
        }
        $this->client->loginUser(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $principal->during($this->client, fn() => $this->client->request('POST', '/_components/Finance:ImportPreviewList', ['data' => sprintf('{"props":%s}', $props)], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
    }

    /**
     * Sends the upload form, preselected with the account, with this file.
     * With $forced every value of the form that names the account names this one instead, as a forged request would.
     *
     * @return array{Crawler, string} the answer and the name of the file field
     */
    private function send(Account $account, string $name, string $content, ?Account $forced = null): array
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

    /** Uploads the file and follows to the preview. */
    private function uploadAndFollow(Account $account, string $name, string $content): Crawler
    {
        $this->send($account, $name, $content);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();
        self::assertResponseStatusCodeSame(200);

        return $page;
    }

    /** Only the booking known before is stored, and no file. */
    private function assertNothingImported(): void
    {
        self::assertSame(1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
        self::assertSame(1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'));
        self::assertStorageHolds();
    }
}
