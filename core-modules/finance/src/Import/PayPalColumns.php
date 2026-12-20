<?php

namespace Vereinshafen\Finance\Import;

/** Column names of the PayPal activity download: German names map to the English ones. */
final class PayPalColumns
{
    public const array REQUIRED = ['Date', 'Currency', 'Gross', 'Fee', 'Net', 'Transaction ID'];

    private const array GERMAN = [
        'Datum' => 'Date',
        'Uhrzeit' => 'Time',
        'Name' => 'Name',
        'Typ' => 'Type',
        'Währung' => 'Currency',
        'Brutto' => 'Gross',
        'Gebühr' => 'Fee',
        'Netto' => 'Net',
        'Absender E-Mail-Adresse' => 'From Email Address',
        'Empfänger E-Mail-Adresse' => 'To Email Address',
        'Transaktionscode' => 'Transaction ID',
        'Artikelbezeichnung' => 'Item Title',
        'Guthaben' => 'Balance',
        'Betreff' => 'Subject',
        'Hinweis' => 'Note',
        'Auswirkung auf Guthaben' => 'Balance Impact',
    ];

    private const array ENGLISH = [
        'Date', 'Time', 'Name', 'Type', 'Currency', 'Gross', 'Fee', 'Net', 'From Email Address', 'To Email Address',
        'Transaction ID', 'Item Title', 'Balance', 'Subject', 'Note', 'Balance Impact',
    ];

    /**
     * @param list<string> $header
     *
     * @return array{bool, array<string, string>} whether the file is German, and the header name of each known column
     */
    public static function map(array $header): array
    {
        $german = in_array('Datum', $header, true);
        $map = [];
        foreach ($header as $name) {
            $canonical = $german ? (self::GERMAN[$name] ?? null) : (in_array($name, self::ENGLISH, true) ? $name : null);
            if ($canonical !== null) {
                $map[$canonical] = $name;
            }
        }

        return [$german, $map];
    }
}
