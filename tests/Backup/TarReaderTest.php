<?php

namespace Vereinshafen\Core\Tests\Backup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Backup\TarReader;
use Vereinshafen\Core\Backup\TarWriter;
use Vereinshafen\Core\Backup\UnsafeArchiveException;

/** Archives that end too early or carry a malformed header, built with the writer or by hand as ustar blocks. */
final class TarReaderTest extends TestCase
{
    private const int BLOCK = 512;

    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/vereinshafen-tar-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->folder);
    }

    /** @return iterable<string, array{string}> */
    public static function cuts(): iterable
    {
        yield 'cut at a gzip member boundary inside an entry' => ['member boundary'];
        yield 'an entry claiming more bytes than follow' => ['size beyond the archive'];
        yield 'part of a header at the end' => ['partial header'];
    }

    #[Test]
    #[DataProvider('cuts')]
    public function SEC_02_CutArchiveRefused(string $case): void
    {
        [$whole, $cut] = match ($case) {
            'member boundary' => $this->cutAtMemberBoundary(),
            'size beyond the archive' => [
                self::manifest() . self::entry('files/a.txt', '12345'),
                self::manifest() . self::header('files/a.txt', sprintf('%011o', 100000)) . self::padded('12345'),
            ],
            'partial header' => [
                self::manifest() . self::entry('files/a.txt', 'abc'),
                self::manifest() . substr(self::header('files/a.txt', sprintf('%011o', 3)), 0, 300),
            ],
            default => self::fail('Unknown case ' . $case),
        };

        self::assertSame(-1, $this->read($whole), 'The whole archive is not read to its end.');

        $this->expectException(UnsafeArchiveException::class);
        $this->read($cut);
    }

    #[Test]
    public function SEC_02_MalformedSizeRefused(): void
    {
        self::assertSame(-1, $this->read(self::manifest() . self::header('files/a.txt', '00000000001') . self::padded('x')), 'A well-formed size is refused.');

        foreach (['00000000x01', '-0000000001'] as $size) {
            try {
                $this->read(self::manifest() . self::header('files/a.txt', $size) . self::padded('x'));
                self::fail(sprintf('The size field "%s" is accepted.', $size));
            } catch (UnsafeArchiveException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * An archive of the writer whose second gzip member starts inside a file of random bytes, and the same
     * archive cut at the end of its first member.
     *
     * @return array{string, string} the whole archive and the cut one
     */
    private function cutAtMemberBoundary(): array
    {
        $source = $this->folder . '/quelle';
        file_put_contents($source, random_bytes(4 * self::BLOCK));
        $archive = $this->folder . '/geschrieben.tar.gz';
        $writer = new TarWriter($archive);
        $writer->addString('manifest.json', '{}');
        $writer->addFile('files/rand.bin', $source, 0, 2 * self::BLOCK);
        $boundary = $writer->endMember();
        $writer->addFile('files/rand.bin', $source, 2 * self::BLOCK);
        $writer->addString('db/core__x.jsonl', "{}\n");
        $writer->endMember();

        $whole = (string) file_get_contents($archive);
        self::assertLessThan(strlen($whole), $boundary);

        return [$whole, substr($whole, 0, $boundary)];
    }

    /** Reads the archive with this content to its end, returning what the reader returns. */
    private function read(string $content): int
    {
        $path = $this->folder . '/archiv-' . bin2hex(random_bytes(4)) . '.tar.gz';
        file_put_contents($path, str_starts_with($content, "\x1f\x8b") ? $content : (string) gzencode($content));

        return (new TarReader($path))->read(static function (): void {}, PHP_INT_MAX);
    }

    private static function manifest(): string
    {
        return self::entry('manifest.json', '{}');
    }

    private static function entry(string $name, string $content): string
    {
        return self::header($name, sprintf('%011o', strlen($content))) . self::padded($content);
    }

    private static function padded(string $content): string
    {
        $rest = strlen($content) % self::BLOCK;

        return $content . ($rest === 0 ? '' : str_repeat("\0", self::BLOCK - $rest));
    }

    /** A ustar header of a file with this size field (11 characters) and a correct checksum. */
    private static function header(string $name, string $size): string
    {
        $header = str_pad(implode('', [
            str_pad($name, 100, "\0"),
            str_pad('0000644', 8, "\0"),
            str_pad('0000000', 8, "\0"),
            str_pad('0000000', 8, "\0"),
            str_pad($size, 12, "\0"),
            str_pad(sprintf('%011o', 1767225600), 12, "\0"),
            str_repeat(' ', 8),
            '0',
            str_repeat("\0", 100),
            str_pad('ustar', 6, "\0") . '00',
        ]), self::BLOCK, "\0");
        $sum = array_sum(array_map(ord(...), str_split($header)));

        return substr_replace($header, sprintf('%06o', $sum) . "\0 ", 148, 8);
    }
}
