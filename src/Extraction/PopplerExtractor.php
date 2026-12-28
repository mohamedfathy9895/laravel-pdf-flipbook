<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

use Generator;
use Symfony\Component\Process\Process;

/** Reads the words of a PDF, with their positions, using Poppler's pdftotext. */
final class PopplerExtractor
{
    public function __construct(
        private readonly string $binary = 'pdftotext',
        private readonly float $timeout = 300,
        private readonly LigatureRepair $repair = new LigatureRepair,
        private readonly ReadingOrder $order = new ReadingOrder,
        private readonly string $pdfinfo = 'pdfinfo',
    ) {}

    /** Poppler's own pdftotext; the Xpdf program of the same name lacks what is needed. */
    public function available(): bool
    {
        try {
            $process = new Process([$this->binary, '-v'], timeout: 15);
            $process->run();

            return str_contains($process->getOutput().$process->getErrorOutput(), 'poppler');
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return Generator<int, PageText> page number => text */
    public function pages(string $pdf): Generator
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'flipbook-'.bin2hex(random_bytes(8));
        if (! mkdir($directory, 0700)) {
            throw new PdfReadException('The temporary folder cannot be written.');
        }
        $copy = $directory.DIRECTORY_SEPARATOR.'copy.pdf';
        $output = $directory.DIRECTORY_SEPARATOR.'words.html';

        try {
            $source = $this->repair->repair($pdf, $copy) > 0 ? $copy : $pdf;
            (new Process([$this->binary, '-cropbox', '-bbox', '-enc', 'UTF-8', $source, $output], timeout: $this->timeout))->mustRun();
            yield from $this->parse($output, $this->turned($pdf));
        } finally {
            foreach ([$copy, $output] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory);
        }
    }

    /**
     * The pages that are shown turned to the side. pdftotext places their words
     * as they are seen, but gives the width and height from before the turn.
     *
     * @return array<int, true>
     */
    private function turned(string $pdf): array
    {
        if ($this->pdfinfo === '') {
            return [];
        }
        try {
            $process = new Process([$this->pdfinfo, '-f', '1', '-l', '999999', $pdf], timeout: $this->timeout);
            $process->run();
        } catch (\Throwable) {
            return [];
        }
        preg_match_all('~^Page\s+(\d+) rot:\s+(?:90|270)\s*$~m', $process->getOutput(), $m);

        return array_fill_keys(array_map(intval(...), $m[1]), true);
    }

    /**
     * @param  array<int, true>  $turned
     * @return Generator<int, PageText>
     */
    private function parse(string $file, array $turned): Generator
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            throw new PdfReadException('Poppler wrote no text.');
        }
        try {
            $number = 0;
            $width = $height = 0.0;
            $words = [];
            // Read by line, not as XML: damaged fonts can yield characters XML forbids.
            while (($line = fgets($handle)) !== false) {
                if (preg_match('~<page width="([\d.]+)" height="([\d.]+)"~', $line, $m)) {
                    [$width, $height, $words] = [(float) $m[1], (float) $m[2], []];
                } elseif (preg_match('~<word xMin="([\d.-]+)" yMin="([\d.-]+)" xMax="([\d.-]+)" yMax="([\d.-]+)">(.*)</word>~s', $line, $m)) {
                    $text = html_entity_decode(mb_scrub($m[5], 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $words[] = new Word(ArabicText::toReadingOrder($text), (float) $m[1], (float) $m[2], (float) $m[3], (float) $m[4]);
                } elseif (str_contains($line, '</page>')) {
                    $number++;
                    $all = implode(' ', array_map(static fn (Word $w): string => $w->text, $words));
                    [$w, $h] = isset($turned[$number]) ? [$height, $width] : [$width, $height];
                    yield $number => new PageText($number, $w, $h, $this->order->lines($words), TextQuality::of($all));
                }
            }
        } finally {
            fclose($handle);
        }
    }
}
