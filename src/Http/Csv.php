<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Tables for spreadsheets. */
final class Csv
{
    /** @param iterable<list<string|int|null>> $rows */
    public static function response(string $file, iterable $rows): StreamedResponse
    {
        return new StreamedResponse(static function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            // Tells Excel that the letters are UTF-8.
            fwrite($out, "\u{FEFF}");
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '', eol: "\r\n");
            }
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', str_replace(['/', '\\'], '-', $file), (string) preg_replace('~[^\x20-\x7E]+|[%/\\\\]~', '_', $file)),
        ]);
    }

    /** Spreadsheets run a cell that begins like a formula. Readers write some of them. */
    public static function cell(string|int|null $value): string|int|null
    {
        return is_string($value) && preg_match('~^[\s\x{FEFF}]*[=+\-@\t\r|]~u', $value) === 1 ? "'$value" : $value;
    }
}
