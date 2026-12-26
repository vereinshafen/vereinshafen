<?php

namespace Vereinshafen\Finance\Import;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** A file format; a tagged service. An extension adds one (IMP-06). */
#[AutoconfigureTag('finance.file_format')]
interface FileFormatInterface
{
    /** Stored as finance__intake.source. */
    public function key(): string;

    /** Translation key in the domain of the format's owner. */
    public function label(): string;

    /** $head: the first 4096 bytes. */
    public function recognises(string $fileName, string $head): bool;

    /** @param string $kind the key of the account kind */
    public function fits(string $kind): bool;

    /** @throws UnreadableFileException when the file as a whole cannot be read */
    public function parse(string $path): ParsedStatement;
}
