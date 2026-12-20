<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingService;

final class FinanceAccessTest extends FinanceTestCase
{
    /**
     * @param list<string> $openTo who may open it: "read", "book" (which may read as well), "configure" or "close"
     * @param string|null  $form   the page with the form that is sent to the path; null: the path is a page
     */
    #[Test]
    #[DataProvider('routes')]
    public function ROLE_05_RightsOfThePages(string $path, array $openTo, ?string $form = null): void
    {
        $account = self::storeAccount();
        $archived = self::storeCategory('Altes Vereinsheim');
        $archived->archiveAt(new DateTimeImmutable('2025-06-01'));
        self::service(EntityManagerInterface::class)->flush();
        $booking = self::storeBooking($account, -5000);
        $ids = [
            '{account}' => (string) $account->getId(),
            '{category}' => (string) self::storeCategory('Bootspflege')->getId(),
            '{archived}' => (string) $archived->getId(),
            '{booking}' => (string) $booking->getId(),
            '{transfer}' => (string) self::storeBooking($account, 3000, kind: BookingKind::Transfer)->getId(),
        ];
        if (str_contains($path, '{receipt}')) {
            $ids['{receipt}'] = (string) self::storeReceipt($booking)->getId();
        }
        $path = strtr($path, $ids);
        $form = $form === null ? null : strtr($form, $ids);

        // Who may comes last: a form is sent successfully only once.
        $accounts = ['none' => [], 'read' => ['finance.read'], 'configure' => ['finance.configure'], 'close' => ['finance.close'], 'book' => ['finance.read', 'finance.book']];
        foreach (array_diff_key($accounts, array_flip($openTo)) + $accounts as $name => $rights) {
            $principal = $rights === [] ? new TestPrincipal('member:none') : self::principal('member:' . $name, $rights);
            $form === null ? $this->requestAs($principal, $path) : $this->submitAs($principal, $form, $path);

            if (!in_array($name, $openTo, true)) {
                self::assertResponseStatusCodeSame(403, $name);
            } elseif ($form === null) {
                self::assertResponseStatusCodeSame(200, $name);
            } else {
                self::assertResponseRedirects(message: $name);
            }
        }
    }

    /** @return iterable<string, array{0: string, 1: list<string>, 2?: string}> */
    public static function routes(): iterable
    {
        yield 'bookings' => ['/finance', ['read', 'book']];
        yield 'page of a booking' => ['/finance/bookings/{booking}', ['read', 'book']];
        yield 'accounts' => ['/finance/accounts', ['read', 'book']];
        yield 'new booking' => ['/finance/bookings/new', ['book']];
        yield 'editing a booking' => ['/finance/bookings/{booking}/edit', ['book']];
        yield 'splitting' => ['/finance/bookings/{booking}/split', ['book'], '/finance/bookings/{booking}'];
        yield 'marking a transfer' => ['/finance/bookings/{booking}/transfer', ['book'], '/finance/bookings/{booking}'];
        yield 'undoing a transfer' => ['/finance/bookings/{transfer}/regular', ['book'], '/finance/bookings/{transfer}'];
        yield 'transfer between areas' => ['/finance/area-transfers/new', ['book']];
        yield 'new account' => ['/finance/accounts/new', ['configure']];
        yield 'editing an account' => ['/finance/accounts/{account}', ['configure']];
        yield 'categories' => ['/finance/categories', ['configure']];
        yield 'new category' => ['/finance/categories/new', ['configure']];
        yield 'editing a category' => ['/finance/categories/{category}', ['configure']];
        yield 'archiving a category' => ['/finance/categories/{category}/archive', ['configure'], '/finance/categories/{category}'];
        yield 'restoring a category' => ['/finance/categories/{archived}/restore', ['configure'], '/finance/categories/{archived}'];
        yield 'tax spheres' => ['/finance/spheres', ['configure']];
        yield 'years' => ['/finance/years', ['close']];
        yield 'closing a year' => ['/finance/years/2025/close', ['close'], '/finance/years'];
        yield 'attaching a receipt' => ['/finance/bookings/{booking}/receipts', ['book'], '/finance/bookings/{booking}'];
        yield 'removing a receipt' => ['/finance/bookings/{booking}/receipts/{receipt}/remove', ['book'], '/finance/bookings/{booking}'];
    }

    #[Test]
    public function ROLE_05_OtherAreasStayHidden(): void
    {
        $festival = self::area('Sommerfest');
        $giro = self::storeAccount('Giro Nord');
        $cash = self::storeAccount('Festkasse', $festival, AccountKind::Cash);
        self::storeBooking($cash, 4500, '2025-03-01', 'Standgeld');
        $shared = self::storeBooking($giro, -23800, '2025-02-01', 'Plakate drucken', parts: [[self::area(), null, -6000], [$festival, null, -17800]]);
        $hidden = self::storeBooking($giro, -50000, '2025-01-15', 'Miete Vereinsheim');
        $reader = self::principal('member:1', ['finance.read'], $festival);
        // A paired transfer whose other side lies in an area the reader may not read.
        $out = self::storeBooking($cash, -7000, '2025-04-01', 'Einzahlung Kasse');
        $in = self::storeBooking($giro, 7000, '2025-04-01', 'Geheime Gegenbuchung');
        self::actAs();
        self::service(BookingService::class)->markTransfer((int) $out->getId(), (int) $in->getId());

        $page = $this->requestAs($reader, '/finance/accounts');
        self::assertResponseStatusCodeSame(200);
        self::assertRows(['Festkasse'], $page);

        $page = $this->requestAs($reader, '/finance');
        self::assertResponseStatusCodeSame(200);
        self::assertRows(['Einzahlung Kasse', 'Standgeld', 'Plakate drucken'], $page);
        self::assertStringNotContainsString('Giro Nord', $page->filter('[data-list]')->text(), 'The filter offers an account of another area.');

        $this->requestAs($reader, '/finance/bookings/' . $hidden->getId());
        self::assertResponseStatusCodeSame(404);
        $text = $this->requestAs($reader, '/finance/bookings/' . $out->getId())->filter('#content')->text();
        self::assertStringContainsString('einsehen darfst', $text);
        self::assertStringNotContainsString('Geheime Gegenbuchung', $text);
        self::assertStringNotContainsString('Noch keine Gegenbuchung', $text);
        $page = $this->requestAs($reader, '/finance/bookings/' . $shared->getId());
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Plakate drucken', $page->filter('#content')->text());

        // The split form itself, for an account that reads everything but books in its own area only.
        $booker = self::principal('member:2', ['finance.read']);
        self::principal('member:2', ['finance.book'], $festival);
        $this->requestSplitAs($booker, (int) $hidden->getId());
        self::assertResponseStatusCodeSame(403);
        // Shows as well that the refused request was a valid one.
        $this->requestSplitAs(self::principal('member:3', ['finance.read', 'finance.book']), (int) $hidden->getId());
        self::assertResponseStatusCodeSame(200);
    }

    /** Requests the component of the split form directly, with the properties it has on the page the administrator sees. */
    private function requestSplitAs(TestPrincipal $principal, int $booking): void
    {
        $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
        $page = $this->client->request('GET', '/finance/bookings/' . $booking);
        self::assertResponseStatusCodeSame(200);
        $props = $page->filter('[data-live-name-value="Finance:Split"]')->attr('data-live-props-value');
        self::assertNotNull($props);
        $principal->during($this->client, fn() => $this->client->request('POST', '/_components/Finance:Split', ['data' => sprintf('{"props":%s}', $props)], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
    }

    /** Sends the form with this action as this account; it comes from the page as the administrator sees it, in the same session, so its token is valid. */
    private function submitAs(TestPrincipal $principal, string $page, string $action): void
    {
        $this->client->loginUser(self::stored(Admin::class, ['username' => AdminFixture::USERNAME]), AdminFixture::FIREWALL);
        $form = $this->client->request('GET', $page)->filter(sprintf('form[action="%s"]', $action));
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $form, sprintf('The page has not exactly one form for "%s".', $action));
        $form = $form->form();
        if ($form->has('file')) {
            $file = $form['file'];
            self::assertInstanceOf(FileFormField::class, $file);
            $file->upload(self::upload('Quittung.pdf', self::receiptContent())->getPathname());
        }
        $principal->during($this->client, fn() => $this->client->submit($form));
    }
}
