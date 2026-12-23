<?php

namespace Vereinshafen\Core\Backup;

use DeflateContext;
use RuntimeException;

/** Writes a tar stream as a series of gzip members of at most $memberBytes of tar data (E88). */
final class TarWriter
{
    private const int BLOCK = 512;
    public const int MEMBER_BYTES = 8 * 1024 * 1024;
    private const int CHUNK = 1024 * 1024;

    /** @var resource */
    private $handle;
    private ?DeflateContext $deflate = null;
    private int $memberSize = 0;

    /** Opens $path for appending; cuts it back to $length first (a continued step). */
    public function __construct(string $path, int $length = 0, private readonly int $memberBytes = self::MEMBER_BYTES)
    {
        $handle = fopen($path, 'cb');
        if ($handle === false || !ftruncate($handle, max(0, $length)) || fseek($handle, $length) !== 0) {
            throw new RuntimeException(sprintf('The archive %s cannot be opened.', $path));
        }
        $this->handle = $handle;
    }

    /**
     * Writes a file, or the part of it from $offset on for $length bytes. The header is written with the
     * part at offset 0, the padding with the part that reaches the end; the parts follow each other.
     */
    public function addFile(string $name, string $sourcePath, int $offset = 0, ?int $length = null): void
    {
        $size = filesize($sourcePath);
        $source = fopen($sourcePath, 'rb');
        if ($size === false || $source === false) {
            throw new RuntimeException(sprintf('The file %s cannot be read.', $sourcePath));
        }
        try {
            if ($offset === 0) {
                $this->writeHeader($name, '0', $size);
            }
            fseek($source, $offset);
            $remaining = min($length ?? $size, $size - $offset);
            $end = $offset + $remaining;
            while ($remaining > 0) {
                $piece = fread($source, min(self::CHUNK, $remaining));
                if ($piece === false || $piece === '') {
                    throw new RuntimeException(sprintf('The file %s ended early.', $sourcePath));
                }
                $this->write($piece);
                $remaining -= strlen($piece);
            }
        } finally {
            fclose($source);
        }
        if ($end >= $size) {
            $this->pad($size);
        }
    }

    /** Writes $length zero bytes of a file whose header said $size bytes; the padding with the part that reaches the end. */
    public function addZeros(int $length, int $size, bool $last): void
    {
        for ($rest = $length; $rest > 0; $rest -= self::CHUNK) {
            $this->write(str_repeat("\0", min(self::CHUNK, $rest)));
        }
        if ($last) {
            $this->pad($size);
        }
    }

    public function addString(string $name, string $content): void
    {
        $this->writeHeader($name, '0', strlen($content));
        $this->write($content);
        $this->pad(strlen($content));
    }

    public function addDirectory(string $name): void
    {
        $this->writeHeader(rtrim($name, '/') . '/', '5', 0);
    }

    /** Ends the current gzip member, flushes; returns the archive length that is safe to continue from. */
    public function endMember(): int
    {
        if ($this->deflate !== null) {
            fwrite($this->handle, (string) deflate_add($this->deflate, '', ZLIB_FINISH));
            $this->deflate = null;
            $this->memberSize = 0;
        }
        fflush($this->handle);

        return (int) ftell($this->handle);
    }

    private function writeHeader(string $name, string $type, int $size): void
    {
        $plain = rtrim($name, '/');
        $isDirectory = $type === '5';
        $headerName = $name;
        if (strlen($name) > 100 || preg_match('/[^\x20-\x7e]/', $name) === 1) {
            $this->write($this->header('PaxHeader/' . substr(hash('crc32b', $name), 0, 8), 'x', strlen($this->paxRecord('path', $plain)), 0644)
                . $this->padded($this->paxRecord('path', $plain)));
            $headerName = 'pax-' . substr(hash('crc32b', $name), 0, 8) . ($isDirectory ? '/' : '');
        }
        $this->write($this->header($headerName, $type, $size, $isDirectory ? 0755 : 0644));
    }

    private function paxRecord(string $key, string $value): string
    {
        $body = ' ' . $key . '=' . $value . "\n";
        $length = strlen($body) + 1;
        while (strlen((string) $length) + strlen($body) !== $length) {
            $length = strlen((string) $length) + strlen($body);
        }

        return $length . $body;
    }

    private function header(string $name, string $type, int $size, int $mode): string
    {
        $fields = pack(
            'a100a8a8a8a12a12A8a1a100a6a2a32a32a8a8a155',
            $name,
            sprintf('%07o', $mode),
            sprintf('%07o', 0),
            sprintf('%07o', 0),
            sprintf('%011o', $size),
            sprintf('%011o', time()),
            '',
            $type,
            '',
            'ustar',
            '00',
            '',
            '',
            '',
            '',
            '',
        );
        $sum = 0;
        for ($i = 0, $n = strlen($fields); $i < $n; ++$i) {
            $sum += ord($fields[$i]);
        }
        // The checksum field is counted as blanks; pack() wrote it as such.
        $checksum = sprintf('%06o', $sum) . "\0 ";

        return str_pad(substr_replace($fields, $checksum, 148, 8), self::BLOCK, "\0");
    }

    private function padded(string $content): string
    {
        $rest = strlen($content) % self::BLOCK;

        return $rest === 0 ? $content : $content . str_repeat("\0", self::BLOCK - $rest);
    }

    private function pad(int $size): void
    {
        $rest = $size % self::BLOCK;
        if ($rest !== 0) {
            $this->write(str_repeat("\0", self::BLOCK - $rest));
        }
    }

    /** Writes tar data into the current member, which ends when it holds $memberBytes. */
    private function write(string $data): void
    {
        $position = 0;
        $length = strlen($data);
        while ($position < $length) {
            $piece = substr($data, $position, $this->memberBytes - $this->memberSize);
            $this->deflate ??= deflate_init(ZLIB_ENCODING_GZIP) ?: throw new RuntimeException('zlib cannot compress.');
            fwrite($this->handle, (string) deflate_add($this->deflate, $piece, ZLIB_NO_FLUSH));
            $this->memberSize += strlen($piece);
            $position += strlen($piece);
            if ($this->memberSize >= $this->memberBytes) {
                $this->endMember();
            }
        }
    }
}
