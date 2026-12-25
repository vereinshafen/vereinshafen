<?php

namespace Vereinshafen\Finance\Import;

use DOMDocument;
use Genkgo\Camt\Config;
use Genkgo\Camt\DTO\Balance;
use Genkgo\Camt\DTO\Creditor;
use Genkgo\Camt\DTO\Debtor;
use Genkgo\Camt\DTO\Entry;
use Genkgo\Camt\DTO\IbanAccount;
use Genkgo\Camt\DTO\RecordWithBalances;
use Genkgo\Camt\Exception\InvalidMessageException;
use Genkgo\Camt\Reader;
use Throwable;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Intake\IncomingBooking;
use Vereinshafen\Finance\Intake\StatementBalance;

/** camt.052 account reports and camt.053 statements, read with genkgo/camt. */
final class CamtFormat implements FileFormatInterface
{
    private const string NAMESPACE_PATTERN = '~urn:iso:std:iso:20022:tech:xsd:camt\.05[234]\.\d{3}\.\d{2}~';

    public function key(): string
    {
        return 'camt';
    }

    public function label(): string
    {
        return 'import.format.camt';
    }

    public function recognises(string $fileName, string $head): bool
    {
        if (preg_match(self::NAMESPACE_PATTERN, $head, $match) !== 1) {
            return false;
        }
        foreach (Config::getDefault()->getMessageFormats() as $format) {
            if ($format->getXmlNs() === $match[0]) {
                return true;
            }
        }

        return false;
    }

    public function fits(AccountKind $kind): bool
    {
        return $kind === AccountKind::Bank;
    }

    public function parse(string $path): ParsedStatement
    {
        try {
            return $this->read($path);
        } catch (Throwable) {
            throw new UnreadableFileException('import.unreadable.broken_file');
        }
    }

    private function read(string $path): ParsedStatement
    {
        $xml = (string) file_get_contents($path);
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument();
            if (!$document->loadXML($xml, LIBXML_NONET)) {
                throw new UnreadableFileException('import.unreadable.broken_file');
            }
            // No document type declaration: a short internal entity, referenced often, would be
            // expanded into the data by the reader (entity blowup).
            if ($document->doctype !== null) {
                throw new UnreadableFileException('import.unreadable.broken_file');
            }
            try {
                $message = (new Reader(Config::getDefault()))->readDom($document);
            } catch (InvalidMessageException) {
                $config = Config::getDefault();
                $config->disableXsdValidation();
                $message = (new Reader($config))->readDom($document);
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $identifier = null;
        $closing = null;
        $bookings = [];
        $unreadable = [];
        $ids = new ExternalId();
        $position = 0;
        foreach ($message->getRecords() as $record) {
            $account = $record->getAccount();
            $identifier ??= $account instanceof IbanAccount ? (string) $account->getIban() : null;
            if ($record instanceof RecordWithBalances) {
                $closing = self::closing($record, $closing);
            }
            foreach ($record->getEntries() as $entry) {
                ++$position;
                $booking = $this->booking($entry, $position, $ids, $unreadable);
                if ($booking !== null) {
                    $bookings[] = $booking;
                }
            }
        }

        return new ParsedStatement($identifier, $bookings, $unreadable, $closing);
    }

    private static function closing(RecordWithBalances $record, ?StatementBalance $latest): ?StatementBalance
    {
        foreach ($record->getBalances() as $balance) {
            if ($balance->getType() !== Balance::TYPE_CLOSING || $balance->getAmount()->getCurrency()->getCode() !== 'EUR') {
                continue;
            }
            if ($latest === null || $balance->getDate() >= $latest->on) {
                $latest = new StatementBalance((int) $balance->getAmount()->getAmount(), $balance->getDate());
            }
        }

        return $latest;
    }

    /** @param list<UnreadableEntry> $unreadable */
    private function booking(Entry $entry, int $position, ExternalId $ids, array &$unreadable): ?IncomingBooking
    {
        $bookedOn = $entry->getBookingDate();
        $indicator = $entry->getCreditDebitIndicator();
        $currency = $entry->getAmount()->getCurrency()->getCode();
        if ($bookedOn === null || !in_array($indicator, ['CRDT', 'DBIT'], true)) {
            $unreadable[] = new UnreadableEntry($position, 'import.unreadable.no_date');

            return null;
        }
        if ($entry->getStatus() !== 'BOOK') {
            $unreadable[] = new UnreadableEntry($position, 'import.unreadable.not_booked');

            return null;
        }
        if ($currency !== 'EUR') {
            $unreadable[] = new UnreadableEntry($position, 'import.unreadable.currency', ['%currency%' => $currency]);

            return null;
        }

        $name = '';
        $iban = '';
        $lines = [];
        $detail = $entry->getTransactionDetail();
        if ($detail !== null) {
            $class = $indicator === 'CRDT' ? Debtor::class : Creditor::class;
            foreach ($detail->getRelatedParties() as $party) {
                if ($party->getRelatedPartyType() instanceof $class) {
                    $name = (string) $party->getRelatedPartyType()->getName();
                    $account = $party->getAccount();
                    $iban = $account instanceof IbanAccount ? (string) $account->getIban() : '';
                    break;
                }
            }
            foreach ($detail->getRemittanceInformation()?->getUnstructuredBlocks() ?? [] as $block) {
                $lines[] = $block->getMessage();
            }
        }
        $purpose = implode(' ', $lines);
        $additional = trim((string) $entry->getAdditionalInfo());
        if ($purpose === '') {
            $purpose = $additional;
        }
        if ($name === '') {
            $name = $additional;
        }

        $cents = (int) $entry->getAmount()->getAmount();

        return new IncomingBooking(
            $ids->next($bookedOn, $entry->getAccountServicerReference(), $cents, $iban, $name, $purpose),
            $bookedOn,
            $entry->getValueDate(),
            $cents,
            $name,
            $iban,
            $purpose,
        );
    }
}
