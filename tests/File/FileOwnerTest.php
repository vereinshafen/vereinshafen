<?php

namespace Vereinshafen\Core\Tests\File;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;

/** A module that delivers stored files by their number gets only its own (SEC-10). */
final class FileOwnerTest extends FinanceTestCase
{
    protected static function modules(): array
    {
        return ['finance', 'careless'];
    }

    #[Test]
    public function SEC_10_ModuleDownloadOfForeignFileRefused(): void
    {
        $booking = self::storeBooking(self::storeAccount(), -1250);
        $receipt = (int) self::storeReceipt($booking)->getFile()->getId();
        $own = (int) self::service(FileStorage::class)->store('careless', self::upload('Notiz.txt', "Moin\n"))->getId();

        $this->client->request('GET', '/careless/download?file=' . $own);
        self::assertResponseStatusCodeSame(200, 'The download page of the module does not deliver a file of its own.');

        $this->client->request('GET', '/careless/download?file=' . $receipt);
        self::assertResponseStatusCodeSame(404, 'The download page of a module delivers a receipt stored by finance.');
    }
}
