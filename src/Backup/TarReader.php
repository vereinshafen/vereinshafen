<?php

namespace Vereinshafen\Core\Backup;

use RuntimeException;

/**
 * Reads archives TarWriter wrote, member by member from a member boundary (E88).
 *
 * The parser keeps the entry it is in between calls of read(); a new reader that starts at an offset
 * inside a large entry does not know it.
 */
final class TarReader
{
    private const int BLOCK = 512;
    /** Compressed bytes inflated at a time; a piece cannot inflate to much more than a thousand times its size. */
    private const int PIECE = 4096;
    /** What TarWriter puts into a member, plus room for headers and padding it does not count. */
    private const int MEMBER_LIMIT = TarWriter::MEMBER_BYTES + 1024 * 1024;
    private const int PAX_LIMIT = 64 * 1024;

    private string $buffer = '';
    private int $position = 0;
    private int $offset;
    /** @var array{name: string, type: string, remaining: int, padding: int, content: string}|null */
    private ?array $entry = null;
    private ?string $paxName = null;

    /** @param array{entry: array{name: string, type: string, remaining: int, padding: int, content: string}|null, pax: string|null}|null $state what state() returned at $offset */
    public function __construct(private readonly string $path, int $offset = 0, ?array $state = null)
    {
        $this->offset = $offset;
        $this->entry = $state['entry'] ?? null;
        $this->paxName = $state['pax'] ?? null;
    }

    /**
     * The entry the reader is in at a member boundary, to start a new reader there.
     *
     * @return array{entry: array{name: string, type: string, remaining: int, padding: int, content: string}|null, pax: string|null}
     */
    public function state(): array
    {
        return ['entry' => $this->entry, 'pax' => $this->paxName];
    }

    /**
     * Reads whole members until about $bytes of input are consumed; calls $entry per entry or part of an entry.
     *
     * @param callable(string $name, string $type, string $chunk, bool $last): void $entry type is "file" or "dir"
     *
     * @return int the offset after the last complete member, or -1 at the end
     */
    public function read(callable $entry, int $bytes): int
    {
        $handle = fopen($this->path, 'rb');
        if ($handle === false) {
            throw new UnsafeArchiveException(sprintf('The archive %s cannot be read.', $this->path));
        }
        try {
            $size = (int) (fstat($handle)['size'] ?? 0);
            $start = $this->offset;
            while ($this->offset < $size && $this->offset - $start < $bytes) {
                $this->offset += $this->member($handle, $this->offset, $entry);
            }
        } finally {
            fclose($handle);
        }
        if ($this->offset >= $size) {
            if ($this->entry !== null || strlen($this->buffer) > $this->position) {
                throw new UnsafeArchiveException('The archive is incomplete: it ends inside an entry or a header.');
            }

            return -1;
        }

        return $this->offset;
    }

    /**
     * @param resource                                     $handle
     * @param callable(string, string, string, bool): void $entry
     *
     * @return int the length of the member in the archive
     */
    private function member($handle, int $offset, callable $entry): int
    {
        $context = inflate_init(ZLIB_ENCODING_GZIP);
        if ($context === false) {
            throw new RuntimeException('zlib cannot decompress.');
        }
        $consumed = 0;
        $inflated = 0;
        while (true) {
            fseek($handle, $offset + $consumed);
            $piece = fread($handle, self::PIECE);
            if ($piece === false || $piece === '') {
                throw new UnsafeArchiveException('The archive is incomplete: it ends inside a gzip member.');
            }
            $data = @inflate_add($context, $piece, ZLIB_SYNC_FLUSH);
            if ($data === false) {
                throw new UnsafeArchiveException('The archive is not a series of gzip members.');
            }
            $inflated += strlen($data);
            if ($inflated > self::MEMBER_LIMIT) {
                throw new UnsafeArchiveException('A gzip member of the archive inflates beyond the size of a member.');
            }
            $this->buffer = $this->position === 0 ? $this->buffer . $data : substr($this->buffer, $this->position) . $data;
            $this->position = 0;
            $this->parse($entry);
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                return inflate_get_read_len($context);
            }
            $consumed += strlen($piece);
        }
    }

    /** @param callable(string, string, string, bool): void $entry */
    private function parse(callable $entry): void
    {
        $length = strlen($this->buffer);
        while (true) {
            $current = $this->entry;
            if ($current === null) {
                if ($length - $this->position < self::BLOCK) {
                    return;
                }
                $header = substr($this->buffer, $this->position, self::BLOCK);
                $this->position += self::BLOCK;
                if (trim($header, "\0") !== '') {
                    $this->startEntry($header, $entry);
                }

                continue;
            }
            if ($current['remaining'] > 0) {
                $take = min($current['remaining'], $length - $this->position);
                if ($take === 0) {
                    return;
                }
                $chunk = substr($this->buffer, $this->position, $take);
                $this->position += $take;
                $current['remaining'] -= $take;
                if ($current['type'] === 'pax') {
                    $current['content'] .= $chunk;
                } else {
                    $entry($current['name'], $current['type'], $chunk, $current['remaining'] === 0);
                }
            }
            $skip = min($current['padding'], $length - $this->position);
            $this->position += $skip;
            $current['padding'] -= $skip;
            $this->entry = $current;
            if ($current['remaining'] > 0 || $current['padding'] > 0) {
                return;
            }
            $this->finishEntry();
        }
    }

    /** @param callable(string, string, string, bool): void $entry */
    private function startEntry(string $header, callable $entry): void
    {
        $sum = 0;
        for ($i = 0; $i < self::BLOCK; ++$i) {
            $sum += $i >= 148 && $i < 156 ? 32 : ord($header[$i]);
        }
        if ($sum !== (int) octdec(trim(substr($header, 148, 8), "\0 "))) {
            throw new UnsafeArchiveException('A tar header has a wrong checksum.');
        }
        $flag = $header[156];
        $field = trim(substr($header, 124, 12), "\0 ");
        if (preg_match('/^[0-7]+$/D', $field) !== 1) {
            throw new UnsafeArchiveException('A tar header has a size that is not octal.');
        }
        $size = (int) octdec($field);
        $padding = (-$size) % self::BLOCK;
        $padding = $padding < 0 ? $padding + self::BLOCK : $padding;
        $type = match ($flag) {
            '0', "\0" => 'file',
            '5' => 'dir',
            'x' => 'pax',
            default => throw new UnsafeArchiveException('The archive holds an entry that is neither a file nor a folder.'),
        };
        if ($type === 'pax') {
            if ($size > self::PAX_LIMIT) {
                throw new UnsafeArchiveException('A pax header of the archive is too large.');
            }
            $this->entry = ['name' => '', 'type' => 'pax', 'remaining' => $size, 'padding' => $padding, 'content' => ''];

            return;
        }
        $name = $this->paxName ?? $this->name($header);
        $this->paxName = null;
        $this->checkName($name);
        $this->entry = ['name' => $name, 'type' => $type, 'remaining' => $size, 'padding' => $padding, 'content' => ''];
        if ($size === 0) {
            $entry($name, $type, '', true);
        }
    }

    private function name(string $header): string
    {
        $name = rtrim(substr($header, 0, 100), "\0");
        $prefix = rtrim(substr($header, 345, 155), "\0");

        return rtrim($prefix === '' ? $name : $prefix . '/' . $name, '/');
    }

    private function checkName(string $name): void
    {
        if ($name === '' || str_contains($name, "\0") || str_starts_with($name, '/') || in_array('..', explode('/', $name), true)) {
            throw new UnsafeArchiveException('The archive holds an unsafe name.');
        }
    }

    private function finishEntry(): void
    {
        if ($this->entry !== null && $this->entry['type'] === 'pax') {
            $content = $this->entry['content'];
            for ($at = 0; $at < strlen($content);) {
                $space = strpos($content, ' ', $at);
                $length = (int) substr($content, $at, (int) $space - $at);
                if ($space === false || $length <= 0) {
                    throw new UnsafeArchiveException('A pax header is malformed.');
                }
                $record = substr($content, $space + 1, $length - ($space - $at) - 2);
                if (str_starts_with($record, 'path=')) {
                    $this->paxName = rtrim(substr($record, 5), '/');
                }
                $at += $length;
            }
        }
        $this->entry = null;
    }
}
