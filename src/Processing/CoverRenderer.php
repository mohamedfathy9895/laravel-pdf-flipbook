<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use FlipbookKit\Compression\GhostscriptCompressor;
use Symfony\Component\Process\Process;

/** Draws page 1 as a JPEG with Ghostscript or, without it, Poppler. */
final class CoverRenderer
{
    /** Pixels on the longer side, unless the page is very small. */
    private const SIZE = 2000;

    public function __construct(
        private readonly ?GhostscriptCompressor $ghostscript,
        private readonly string $pdftoppm = 'pdftoppm',
        private readonly float $timeout = 120,
    ) {}

    public function available(): bool
    {
        return $this->ghostscript?->available() || $this->poppler(['-v']);
    }

    /** @param float|null $points longer side of the page, when known */
    public function render(string $pdf, string $target, ?float $points = null): bool
    {
        $dpi = $points > 0 ? max(10, min(300, (int) (self::SIZE * 72 / $points))) : 150;
        if ($this->ghostscript?->available() && $this->ghostscript->renderCover($pdf, $target, $dpi)) {
            return true;
        }
        // pdftoppm adds ".jpg" to the name by itself.
        $made = $target.'.jpg';
        $drawn = $this->poppler([
            '-jpeg', '-singlefile', '-f', '1', '-l', '1', '-cropbox', '-scale-to', (string) self::SIZE,
            (string) realpath($pdf), $target,
        ]);
        clearstatcache(true, $made);

        return $drawn && is_file($made) && filesize($made) > 0 && rename($made, $target);
    }

    /** @param list<string> $arguments */
    private function poppler(array $arguments): bool
    {
        if ($this->pdftoppm === '') {
            return false;
        }
        try {
            return (new Process([$this->pdftoppm, ...$arguments], timeout: $this->timeout))->run() === 0;
        } catch (\Throwable) {
            return false;
        }
    }
}
