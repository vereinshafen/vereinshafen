<?php

namespace Vereinshafen\Core\Tests\Backup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Backup\TarWriter;
use Vereinshafen\Core\Tests\Support\BackupFixture;

final class BackupArchiveTest extends TestCase
{
    /** A short member size, so a small file spans several members. */
    private const int MEMBER_BYTES = 4096;

    /** An entry after the case's own, so the test sees the members read as one archive. */
    private const string LAST = 'ende.txt';

    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/vereinshafen-archive-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->folder);
    }

    /**
     * @return iterable<string, array{string, string|null, bool}> name, content (null: a folder), whether it is written from a file
     */
    public static function entries(): iterable
    {
        yield 'long name' => ['Belege/' . str_repeat('Hafengebuehr-Sommerfest-', 6) . '2025.pdf', "%PDF-1.4\n%%EOF\n", false];
        yield 'umlaut name' => ['Mitglieder/Überweisung für Jörg Müßig.txt', "Grüße aus dem Hafen\n", false];
        yield 'empty file' => ['leer.txt', '', false];
        yield 'empty folder' => ['leerer Ordner', null, false];
        yield 'a file larger than one member' => ['gross.bin', self::largeContent(), true];
    }

    #[Test]
    #[DataProvider('entries')]
    public function OPS_05_TarReadsTheArchive(string $name, ?string $content, bool $fromFile): void
    {
        $archive = $this->folder . '/archiv.tar.gz';
        $writer = new TarWriter($archive, 0, self::MEMBER_BYTES);
        if ($content === null) {
            $writer->addDirectory($name);
        } elseif ($fromFile) {
            $source = $this->folder . '/quelle';
            file_put_contents($source, $content);
            $writer->addFile($name, $source);
        } else {
            $writer->addString($name, $content);
        }
        $writer->addString(self::LAST, 'Ende');
        $writer->endMember();

        $sizes = BackupFixture::memberSizes($archive);
        foreach ($sizes as $size) {
            self::assertLessThanOrEqual(self::MEMBER_BYTES, $size, 'A gzip member holds more tar data than the member size.');
        }
        if ($fromFile) {
            self::assertGreaterThan(1, count($sizes), 'A file larger than one member is in one gzip member.');
        }

        $entries = BackupFixture::entries($archive);
        self::assertArrayHasKey($name, $entries, 'The name did not come out unchanged: ' . implode(', ', array_keys($entries)));
        self::assertSame($content, $entries[$name]);
        if ($content === null) {
            self::assertSame([], array_values(array_filter(array_keys($entries), static fn(string $path): bool => str_starts_with($path, $name . '/'))), 'The empty folder is not empty.');
        }
        self::assertSame('Ende', $entries[self::LAST] ?? null);
    }

    /** About three and a half members of bytes that do not repeat, so gzip cannot shrink them much. */
    private static function largeContent(): string
    {
        $content = '';
        for ($i = 0; strlen($content) < 3 * self::MEMBER_BYTES + 1500; ++$i) {
            $content .= hash('sha256', (string) $i, true);
        }

        return $content;
    }
}
