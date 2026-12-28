<?php

declare(strict_types=1);

namespace FlipbookKit\Limits;

use FlipbookKit\Compression\GhostscriptCompressor;
use Symfony\Component\Process\Process;

/** Counts pages with Poppler or, without it, Ghostscript. */
final class PageCounter
{
    public function __construct(
        private readonly string $pdfinfo = 'pdfinfo',
        private readonly ?GhostscriptCompressor $ghostscript = null,
        private readonly float $timeout = 60,
    ) {}

    public function available(): bool
    {
        if ($this->ghostscript?->available()) {
            return true;
        }
        try {
            return $this->pdfinfo !== '' && (new Process([$this->pdfinfo, '-v'], timeout: 15))->run() === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Number of pages, or null when no tool can tell. */
    public function count(string $pdf): ?int
    {
        return $this->fromPoppler($pdf) ?? $this->ghostscript?->pageCount($pdf);
    }

    private function fromPoppler(string $pdf): ?int
    {
        $path = realpath($pdf);
        if ($this->pdfinfo === '' || $path === false) {
            return null;
        }
        try {
            $process = new Process([$this->pdfinfo, $path], timeout: $this->timeout);
            $process->run();
        } catch (\Throwable) {
            return null;
        }

        return $process->isSuccessful() && preg_match('~^Pages:\s+([1-9]\d*)\s*$~m', $process->getOutput(), $m) ? (int) $m[1] : null;
    }
}
