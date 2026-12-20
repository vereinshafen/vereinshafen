<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Receipt\Receipt;

final class ReceiptPagesTest extends FinanceTestCase
{
    /** @return iterable<string, array{string}> */
    public static function acceptedTypes(): iterable
    {
        yield 'PDF' => ['pdf'];
        yield 'JPEG' => ['jpg'];
        yield 'PNG' => ['png'];
        yield 'WebP' => ['webp'];
        yield 'HEIC' => ['heic'];
        yield 'HEIF' => ['heif'];
    }

    #[Test]
    #[DataProvider('acceptedTypes')]
    public function FIN_08_AttachesAndOpens(string $format): void
    {
        $path = self::bookingPath((int) self::storeBooking(self::storeAccount(), -5000)->getId());
        $content = self::receiptContent($format);

        $this->attach($path, self::upload('Quittung.' . $format, $content));
        self::assertResponseRedirects($path, 303);
        $row = $this->client->followRedirect()->filter('[data-receipt]');
        self::assertCount(1, $row);
        self::assertStringContainsString('Quittung.' . $format, $row->text());

        $this->assertDelivers($content, $row);
    }

    /** @return iterable<string, array{string, string}> what is sent, and a part of the message */
    public static function wrongFiles(): iterable
    {
        yield 'no file' => ['none', 'Wähle eine Datei.'];
        yield 'a text named .pdf' => ['text', 'weder ein PDF noch ein Bild'];
        yield 'over the limit of the server' => ['too large', 'Die Datei ist zu groß.'];
    }

    #[Test]
    #[DataProvider('wrongFiles')]
    public function FIN_08_WrongFileIsRefused(string $file, string $message): void
    {
        $path = self::bookingPath((int) self::storeBooking(self::storeAccount(), -5000)->getId());

        $page = $this->attach($path, match ($file) {
            'none' => null,
            'text' => self::upload('Quittung.pdf', 'Moin'),
            default => new UploadedFile('', 'Quittung.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true),
        });

        self::assertRefusedAt('file', $page);
        self::assertStringContainsString($message, $page->filter('.invalid-feedback')->text());
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__receipt'));
        self::assertStorageHolds();
    }

    #[Test]
    public function FIN_08_RemovesOne(): void
    {
        $booking = self::storeBooking(self::storeAccount(), -5000);
        $path = self::bookingPath((int) $booking->getId());
        $kept = (int) self::storeReceipt($booking, 'Rechnung.pdf')->getId();
        $removed = (int) self::storeReceipt($booking, 'Foto.png', self::receiptContent('png'))->getId();

        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $page->filter(sprintf('[data-receipt="%d"] [data-bs-target="#remove-receipt-%1$d"]', $removed)));
        $this->client->submit($page->filter(sprintf('#remove-receipt-%d form', $removed))->form());
        self::assertResponseRedirects($path, 303);

        self::assertSame($kept, self::stored(Receipt::class, [])->getId());
        self::assertStorageHolds('Rechnung.pdf');
        $row = $this->client->followRedirect()->filter('[data-receipt]');
        self::assertCount(1, $row);
        $this->assertDelivers(self::receiptContent(), $row);
    }

    /** @return iterable<string, array{list<string>|null, list<string>, int, 3?: bool}> rights and their areas (none: everywhere), null: not logged in; the answer; whether the address names another booking */
    public static function readers(): iterable
    {
        yield 'right for the area of the account' => [['finance.read'], ['Verein'], 200];
        yield 'right for the area of a part' => [['finance.read'], ['Sommerfest'], 200];
        yield 'not logged in' => [null, [], 302];
        yield 'without the right' => [['finance.configure'], [], 403];
        yield 'right for another area only' => [['finance.read'], ['Wintermarkt'], 404];
        yield 'address of another booking' => [['finance.read'], [], 404, true];
    }

    /**
     * @param list<string>|null $rights
     * @param list<string>      $areas
     */
    #[Test]
    #[DataProvider('readers')]
    public function FIN_09_OnlyWithTheRight(?array $rights, array $areas, int $status, bool $otherBooking = false): void
    {
        $account = self::storeAccount();
        $booking = self::storeBooking($account, -5000, parts: [[self::area('Sommerfest'), null, -5000]]);
        $other = self::storeBooking($account, -900);
        $receipt = (int) self::storeReceipt($booking)->getId();
        $path = sprintf('%s/receipts/%d', self::bookingPath((int) ($otherBooking ? $other : $booking)->getId()), $receipt);

        if ($rights === null) {
            $this->client->restart();
            $this->client->request('GET', $path);
            self::assertResponseRedirects();
            self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));

            return;
        }

        $reader = self::principal('member:1', $rights, ...array_map(self::area(...), $areas));
        if ($otherBooking) {
            $this->requestAs($reader, self::bookingPath((int) $other->getId()));
            self::assertResponseStatusCodeSame(200);
        }
        $this->requestAs($reader, $path);
        self::assertResponseStatusCodeSame($status);
        if ($status === 200) {
            self::assertSame(self::receiptContent(), $this->client->getInternalResponse()->getContent());
        }
    }

    private static function bookingPath(int $id): string
    {
        return '/finance/bookings/' . $id;
    }

    /** Sends the form for a receipt on the page of the booking; null: without a file. */
    private function attach(string $path, ?UploadedFile $file): Crawler
    {
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        $form = $page->filter('form[action$="/receipts"]');
        self::assertCount(1, $form, 'The page has not exactly one form for a receipt.');
        $form = $form->form();
        self::assertTrue($form->has('file'), 'The form has no field "file".');

        return $file === null
            ? $this->client->submit($form)
            : $this->client->request($form->getMethod(), $form->getUri(), $form->getPhpValues(), ['file' => $file]);
    }

    /** The link in the row of the receipt answers with this content as a download. */
    private function assertDelivers(string $content, Crawler $row): void
    {
        $this->client->click($row->selectLink('Öffnen')->link());
        self::assertResponseStatusCodeSame(200);
        self::assertSame($content, $this->client->getInternalResponse()->getContent());
        self::assertStringStartsWith('attachment;', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }
}
