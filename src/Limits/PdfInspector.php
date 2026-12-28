<?php

declare(strict_types=1);

namespace FlipbookKit\Limits;

use FlipbookKit\Extraction\PdfObjectReader;
use FlipbookKit\Extraction\PdfReadException;

/** Checks an uploaded file by its content, never by its name or stated type. */
final class PdfInspector
{
    public function __construct(
        private readonly PageCounter $counter = new PageCounter,
        private readonly int $maxBytes = 200 * 1024 * 1024,
        private readonly int $maxPages = 1000,
    ) {}

    /**
     * @return int|null number of pages, or null when no tool can tell
     *
     * @throws PdfRejected
     */
    public function inspect(string $path): ?int
    {
        clearstatcache(true, $path);
        $bytes = is_file($path) ? (int) filesize($path) : 0;
        if ($bytes === 0) {
            throw new PdfRejected(Rejection::Empty);
        }
        $this->checkSize($bytes);

        if (! $this->looksLikePdf($path)) {
            throw new PdfRejected(Rejection::NotAPdf);
        }
        try {
            $encrypted = (new PdfObjectReader($path))->isEncrypted();
        } catch (PdfReadException) {
            throw new PdfRejected(Rejection::Damaged);
        }
        if ($encrypted) {
            throw new PdfRejected(Rejection::Encrypted);
        }

        $pages = $this->counter->count($path);
        if ($pages !== null) {
            $this->checkPages($pages);
        }

        return $pages;
    }

    /** Whether a file, or its first part, begins like a PDF. */
    public function looksLikePdf(string $path): bool
    {
        // Readers accept a PDF whose header starts within the first 1024 bytes.
        return str_contains((string) file_get_contents($path, length: 1024), '%PDF-');
    }

    /** Also used before an upload starts, with the size the browser states. */
    public function checkSize(int $bytes): void
    {
        if ($bytes > $this->maxBytes) {
            throw new PdfRejected(Rejection::TooLarge, ['megabytes' => intdiv($this->maxBytes, 1024 * 1024)]);
        }
    }

    public function checkPages(int $pages): void
    {
        if ($pages > $this->maxPages) {
            throw new PdfRejected(Rejection::TooManyPages, ['pages' => $pages, 'limit' => $this->maxPages]);
        }
    }
}
