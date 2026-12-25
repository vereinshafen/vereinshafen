<?php

namespace Vereinshafen\Core\Tests\File;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Vereinshafen\Core\File\FileDownload;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\File\FileUnavailableException;
use Vereinshafen\Core\File\StoredFile;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

final class FileStorageTest extends ModuleTestCase
{
    private const string HTML = "<!DOCTYPE html>\n<html><head><title>Moin</title></head><body><script>alert(1)</script></body></html>\n";
    private const string PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    /** @return iterable<string, array{string, string, string, string}> */
    public static function uploads(): iterable
    {
        yield 'umlauts' => ['Grüße für Änne.txt', "Moin Änne,\r\nbis Sonnabend!\n", 'Grüße für Änne.txt', 'text/plain'];
        yield 'a path in the name' => ['../../Vorstand\Satzung.pdf', self::PDF, 'Satzung.pdf', 'application/pdf'];
        yield 'HTML named .pdf' => ['Rechnung.pdf', self::HTML, 'Rechnung.pdf', 'text/html'];
    }

    #[Test]
    #[DataProvider('uploads')]
    public function MASS_06_StoredFileComesBack(string $name, string $content, string $storedAs, string $type): void
    {
        $id = (int) self::upload($name, $content)->getId();
        self::service(EntityManagerInterface::class)->clear();

        $storage = self::service(FileStorage::class);
        $file = $storage->get($id);
        self::assertSame($storedAs, $file->getOriginalName());
        self::assertSame($type, $file->getMimeType());
        self::assertSame(strlen($content), $file->getSize());
        self::assertSame(hash('sha256', $content), self::connection()->fetchOne('SELECT sha256 FROM core__file WHERE id = ?', [$id]));
        $stream = $storage->open($id);
        try {
            self::assertSame($content, stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function downloads(): iterable
    {
        yield 'name with umlauts' => ['Grüße für Änne.pdf', self::PDF];
        yield 'HTML file' => ['Seite.html', self::HTML];
    }

    #[Test]
    #[DataProvider('downloads')]
    public function MASS_06_FileIsDownloaded(string $name, string $content): void
    {
        $response = self::service(FileDownload::class)->response((int) self::upload($name, $content)->getId(), 'alpha');

        self::assertSame(200, $response->getStatusCode());
        $disposition = (string) $response->headers->get('Content-Disposition');
        self::assertStringStartsWith('attachment;', $disposition);
        self::assertStringContainsString(rawurlencode($name), $disposition, 'The download has another name.');
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $sent = '';
        // The callback takes what the response flushes as well.
        ob_start(static function (string $part) use (&$sent): string {
            $sent .= $part;

            return '';
        });
        try {
            $response->sendContent();
        } finally {
            ob_end_clean();
        }
        self::assertSame($content, $sent);
    }

    #[Test]
    public function SEC_10_OtherOwnerRefused(): void
    {
        $id = (int) self::upload('Satzung.pdf', self::PDF)->getId();
        $download = self::service(FileDownload::class);

        self::assertSame(200, $download->response($id, 'alpha')->getStatusCode(), 'The owner does not get its file.');

        $missing = self::refusal(static fn() => $download->response($id + 1000, 'alpha'));
        self::assertNotNull($missing, 'A missing file is delivered.');
        $foreign = self::refusal(static fn() => $download->response($id, 'beta'));
        self::assertNotNull($foreign, 'The file of another owner is delivered.');
        self::assertSame(
            str_replace((string) ($id + 1000), (string) $id, $missing->getMessage()),
            $foreign->getMessage(),
            'The file of another owner is not answered like a missing one.',
        );
    }

    /** @param callable(): mixed $call */
    private static function refusal(callable $call): ?FileUnavailableException
    {
        try {
            $call();
        } catch (FileUnavailableException $refusal) {
            return $refusal;
        }

        return null;
    }

    /** Stores an upload whose browser calls everything a PDF. */
    private static function upload(string $name, string $content): StoredFile
    {
        $path = self::dataDir() . '/upload';
        file_put_contents($path, $content);

        return self::service(FileStorage::class)->store('alpha', new UploadedFile($path, $name, 'application/pdf', test: true));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
