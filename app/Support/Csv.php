<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads for reports (A11).
 *
 * Rows are written as they're read, so a long date range doesn't have to
 * fit in memory. The file starts with a UTF-8 byte order mark so Excel
 * shows names with accents correctly; other spreadsheets ignore it.
 */
final class Csv
{
    /**
     * @param  list<string>  $header
     * @param  iterable<array<int, string|int|null>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, array_map(self::cell(...), $header), escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * One cell's text. A spreadsheet treats a cell starting with =, +, -, or
     *
     * @ as a formula, so text typed into DutyBoard, such as a unit name or a
     * run number, gets a leading apostrophe to keep it plain text. Numbers,
     * including negative miles, are left as they are.
     */
    public static function cell(string|int|null $value): string
    {
        $value = (string) ($value ?? '');

        if ($value !== '' && ! is_numeric($value) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
