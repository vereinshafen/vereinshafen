<?php

namespace Vereinshafen\Finance\Import;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountService;
use Vereinshafen\Finance\Intake\StatementBalance;
use ZipArchive;

/** Reads an uploaded file or ZIP with the format that recognises it and checks it against the account. */
final readonly class StatementReader
{
    private const int MAX_ENTRIES = 1000;
    private const int MAX_ENTRY_BYTES = 5 * 1024 * 1024;
    private const int MAX_TOTAL_BYTES = 50 * 1024 * 1024;

    /** @param iterable<FileFormatInterface> $formats */
    public function __construct(#[AutowireIterator('finance.file_format')] private iterable $formats)
    {
    }

    /** @throws ImportRefusedException */
    public function read(string $path, string $fileName, Account $account): StatementReading
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        $isZip = str_ends_with(strtolower($fileName), '.zip') || str_starts_with($head, "PK\x03\x04");

        /** @var list<array{string, string}> $files name and path of each file to parse */
        $files = [];
        $temporary = [];
        $unreadable = [];
        try {
            if ($isZip) {
                foreach ($this->entriesOf($path) as $name => $content) {
                    $temp = (string) tempnam(sys_get_temp_dir(), 'import');
                    $temporary[] = $temp;
                    file_put_contents($temp, $content);
                    $files[] = [$name, $temp];
                }
            } else {
                $files[] = [$fileName, $path];
            }

            $source = null;
            $bookings = [];
            $identifier = null;
            $closing = null;
            $closingKey = null;
            foreach ($files as $position => [$name, $file]) {
                $format = $this->formatFor($name, (string) file_get_contents($file, false, null, 0, 4096));
                if ($format === null) {
                    if (!$isZip) {
                        throw new ImportRefusedException(ImportRefusal::NotRecognised);
                    }
                    $unreadable[] = new UnreadableEntry(0, 'import.unreadable.not_recognised', file: $name);

                    continue;
                }
                if (!$format->fits($account->getKind())) {
                    throw new ImportRefusedException(ImportRefusal::WrongKind);
                }
                $source ??= $format;

                try {
                    $statement = $format->parse($file);
                } catch (UnreadableFileException $exception) {
                    $unreadable[] = new UnreadableEntry(0, $exception->reason, $exception->parameters, file: $name);

                    continue;
                }

                $own = AccountService::normalise($account->getIdentifier());
                $stated = AccountService::normalise($statement->accountIdentifier);
                if ($stated !== null && $own !== null && $stated !== $own) {
                    throw new ImportRefusedException(ImportRefusal::OtherAccount);
                }
                $identifier ??= $stated;
                array_push($bookings, ...$statement->bookings);
                foreach ($statement->unreadable as $entry) {
                    $unreadable[] = $entry->inFile($name);
                }
                if ($statement->closing instanceof StatementBalance) {
                    $key = [$statement->closing->on->format('Y-m-d'), $name, $position];
                    if ($closingKey === null || $key > $closingKey) {
                        $closingKey = $key;
                        $closing = $statement->closing;
                    }
                }
            }
            if ($source === null) {
                throw new ImportRefusedException(ImportRefusal::NotRecognised);
            }

            return new StatementReading($source->key(), $source->label(), $this->domainOf($source), $identifier, $bookings, $unreadable, $closing);
        } finally {
            foreach ($temporary as $temp) {
                @unlink($temp);
            }
        }
    }

    private function formatFor(string $name, string $head): ?FileFormatInterface
    {
        foreach ($this->formats as $format) {
            if ($format->recognises($name, $head)) {
                return $format;
            }
        }

        return null;
    }

    /** The translation domain of the owner of a format: the module of its namespace, "finance" for the shipped ones. */
    private function domainOf(FileFormatInterface $format): string
    {
        return $format instanceof CamtFormat || $format instanceof PayPalCsvFormat ? 'finance' : $this->moduleDomain($format);
    }

    private function moduleDomain(FileFormatInterface $format): string
    {
        $parts = explode('\\', $format::class);
        // Vereinshafen\Fixture\ImportFormat\X -> import_format; Vereinshafen\Module\Name\X likewise.
        $segment = $parts[count($parts) - 2] ?? 'finance';

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $segment));
    }

    /**
     * @return iterable<string, string> entry name (flat) to content
     *
     * @throws ImportRefusedException
     */
    private function entriesOf(string $path): iterable
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportRefusedException(ImportRefusal::NotRecognised);
        }
        $entries = [];
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new ImportRefusedException(ImportRefusal::ArchiveTooLarge);
            }
            $total = 0;
            for ($index = 0; $index < $zip->numFiles; ++$index) {
                $stat = $zip->statIndex($index);
                if ($stat === false || str_ends_with($stat['name'], '/')) {
                    continue;
                }
                if ($stat['size'] > self::MAX_ENTRY_BYTES || $total + $stat['size'] > self::MAX_TOTAL_BYTES) {
                    throw new ImportRefusedException(ImportRefusal::ArchiveTooLarge);
                }
                $stream = $zip->getStream($stat['name']);
                $content = $stream === false ? '' : (string) stream_get_contents($stream, self::MAX_ENTRY_BYTES + 1);
                if ($stream !== false) {
                    fclose($stream);
                }
                $total += strlen($content);
                if (strlen($content) > self::MAX_ENTRY_BYTES || $total > self::MAX_TOTAL_BYTES) {
                    throw new ImportRefusedException(ImportRefusal::ArchiveTooLarge);
                }
                $entries[$stat['name']] = $content;
            }
        } finally {
            $zip->close();
        }

        return $entries;
    }
}
