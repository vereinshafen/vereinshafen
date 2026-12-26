<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\AccountKindInterface;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Import\ImportRefusal;
use Vereinshafen\Finance\Import\StatementReader;
use Vereinshafen\Finance\Import\UnreadableEntry;

/** Without the PayPal module the core knows no PayPal (IMP-16). */
final class PayPalAbsentTest extends FinanceTestCase
{
    private const string LIST = '/finance/accounts';
    private const string IMPORT = '/finance/import';
    private const string UNKNOWN = 'Unbekannte Kontoart';
    private const string PAYPAL_FILE = 'paypal-de.csv';

    #[Test]
    public function IMP_16_OnlyBankAndCash(): void
    {
        $keys = array_map(static fn(AccountKindInterface $kind): string => $kind->key(), self::service(AccountKinds::class)->all());
        sort($keys);
        self::assertSame([AccountKinds::BANK, AccountKinds::CASH], $keys);

        $page = $this->client->request('GET', self::LIST . '/new');
        self::assertResponseStatusCodeSame(200);
        $offered = $page->filter('select[name="kind"] option')
            ->reduce(static fn(Crawler $option): bool => $option->attr('value') !== '')
            ->each(static fn(Crawler $option): string => trim($option->text()));
        sort($offered);
        self::assertSame(['Bankkonto', 'Barkasse'], $offered);
    }

    /** @return iterable<string, array{bool}> whether the PayPal file comes inside a ZIP */
    public static function payPalFiles(): iterable
    {
        yield 'plain file' => [false];
        yield 'in ZIP' => [true];
    }

    #[Test]
    #[DataProvider('payPalFiles')]
    public function IMP_16_PayPalFileNotRecognised(bool $inZip): void
    {
        $account = self::storeAccount(kind: AccountKinds::BANK);
        $payPal = self::importFixtureContent(self::PAYPAL_FILE);

        if (!$inZip) {
            $refusal = self::importRefusalOf(static fn() => self::service(StatementReader::class)->read(self::importFile($payPal), 'Download.CSV', $account));
            self::assertSame(ImportRefusal::NotRecognised, $refusal);
            $message = self::service(TranslatorInterface::class)->trans('import.refused.' . ImportRefusal::NotRecognised->value, [], 'finance');
            self::assertStringContainsStringIgnoringCase('camt', $message);
            self::assertStringNotContainsStringIgnoringCase('paypal', $message);
            self::assertStringNotContainsStringIgnoringCase('csv', $message);

            return;
        }

        $zip = self::zipOf([
            'umsaetze.xml' => self::importFixtureContent('camt052-v08-synthetic.xml'),
            'Download.CSV' => $payPal,
        ]);
        $reading = self::service(StatementReader::class)->read($zip, 'umsaetze.zip', $account);

        self::assertCount(3, $reading->bookings);
        self::assertSame(
            [['Download.CSV', 'import.unreadable.not_recognised']],
            array_map(static fn(UnreadableEntry $entry): array => [$entry->file, $entry->reason], $reading->unreadable)
        );
    }

    #[Test]
    public function IMP_16_StoredPayPalAccountUnknown(): void
    {
        $account = self::storeAccount('Vereinskonto online', kind: 'paypal', identifier: 'kasse@example.org');

        self::assertStringContainsString(self::UNKNOWN, self::listRow('Vereinskonto online', $this->client->request('GET', self::LIST))->text());

        $path = self::LIST . '/' . $account->getId();
        $form = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([self::UNKNOWN], $form->filter('select[name="kind"] option')->each(static fn(Crawler $option): string => trim($option->text())));

        $this->save($path, ['name' => 'Online-Konto']);
        self::assertResponseRedirects(self::LIST);
        self::assertSame(
            [['name' => 'Online-Konto', 'kind' => 'paypal']],
            self::connection()->fetchAllAssociative('SELECT name, kind FROM finance__account')
        );

        foreach ([self::IMPORT, self::IMPORT . '?account=' . $account->getId()] as $importPath) {
            $page = $this->client->request('GET', $importPath);
            self::assertResponseStatusCodeSame(200, $importPath);
            $choice = $page->filter('form select option, form input[type="radio"], form input[type="hidden"]')->each(static fn(Crawler $field): string => (string) $field->attr('value'));
            self::assertNotContains((string) $account->getId(), $choice, $importPath);
        }
    }

    #[Test]
    public function IMP_16_NoTextNamesPayPal(): void
    {
        $translator = self::service(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        for ($catalogue = $translator->getCatalogue('de'); $catalogue !== null; $catalogue = $catalogue->getFallbackCatalogue()) {
            foreach ($catalogue->all() as $domain => $messages) {
                foreach ($messages as $id => $message) {
                    self::assertStringNotContainsStringIgnoringCase('paypal', $id . ' ' . $message, sprintf('Message "%s" of domain "%s" (%s) names PayPal.', $id, $domain, $catalogue->getLocale()));
                }
            }
        }

        $account = self::storeAccount(kind: AccountKinds::BANK);
        foreach ([self::LIST, self::LIST . '/new', self::LIST . '/' . $account->getId(), self::IMPORT, self::IMPORT . '?account=' . $account->getId()] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(200, $path);
            self::assertStringNotContainsStringIgnoringCase('paypal', (string) $this->client->getResponse()->getContent(), $path);
        }
    }

    #[Test]
    public function IMP_16_NoCsvLibrary(): void
    {
        self::assertFalse(class_exists('League\Csv\Reader'), 'The CSV library is still shipped.');
    }
}
