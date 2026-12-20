<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailMessage;
use Vereinshafen\Core\Mail\MailService;
use Vereinshafen\Core\Mail\MailState;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** Uses the mail helpers of the base; no module runs. */
final class MailAttachmentTest extends MembersTestCase
{
    protected static function modules(): array
    {
        return [];
    }

    #[Test]
    public function MASS_06_MailCarriesItsFiles(): void
    {
        self::saveMailSettings();
        $files = [
            'Einladung für Änne.txt' => "Moin,\r\n.\r\nbis Sonnabend!\n",
            'Törnplan "2027".bin' => random_bytes(3000),
        ];
        $ids = [];
        foreach ($files as $name => $content) {
            $ids[] = (int) self::storeFile($name, $content)->getId();
        }

        $id = self::service(MailService::class)->send(new MailAddress('anna@example.org'), 'Moin', 'Hallo', attachments: $ids);
        self::runCron();

        self::assertSame(MailState::Sent, self::stored(MailMessage::class, ['id' => $id])->getState());
        self::assertSame([$files], self::mailServer()->files);
    }

    #[Test]
    public function MASS_06_MissingFileFailsTheMail(): void
    {
        self::saveMailSettings();
        $file = self::storeFile('Einladung.txt', 'Moin');
        self::assertTrue(unlink(self::dataDir() . '/files/alpha/' . $file->getStoredName()));

        $service = self::service(MailService::class);
        $failed = $service->send(new MailAddress('anna@example.org'), 'Moin', 'Hallo', attachments: [(int) $file->getId()]);
        $next = $service->send(new MailAddress('bert@example.org'), 'Moin', 'Hallo');
        self::runCron();

        $mail = self::stored(MailMessage::class, ['id' => $failed]);
        self::assertSame(MailState::Failed, $mail->getState());
        self::assertStringContainsString('Einladung.txt', (string) $mail->getError(), 'The reason does not name the file.');
        self::assertSame(MailState::Sent, self::stored(MailMessage::class, ['id' => $next])->getState());
        self::assertSame(['bert@example.org'], self::sentTo());
    }

    private static function storeFile(string $name, string $content): StoredFile
    {
        $path = self::dataDir() . '/' . $name;
        file_put_contents($path, $content);

        return self::service(FileStorage::class)->store('alpha', $path);
    }
}
