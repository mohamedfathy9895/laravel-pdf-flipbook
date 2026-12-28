<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

/**
 * Makes a copy of a PDF from which Poppler reads joined Arabic letters in the
 * right order.
 *
 * Arabic fonts draw pairs such as lam + meem as one glyph. The PDF maps that
 * glyph to its letters in reading order, but Poppler reverses every letter of a
 * right-to-left line, including those inside a glyph, and so swaps them. This
 * reverses the letters beforehand, and Poppler puts them right. They are found
 * in the font's letter map or, in PDFs saved by Chrome, beside the glyph on the
 * page as /ActualText.
 *
 * The copy is only for reading text and must never be shown to readers. The
 * corrected parts are appended as a standard PDF update.
 */
final class LigatureRepair
{
    private const MAX_STREAM_BYTES = 16 * 1024 * 1024;

    /** Longest letter range written out one by one. */
    private const MAX_RANGE = 256;

    /**
     * Writes the repaired copy to $target.
     *
     * @return int how many groups of letters were changed; with 0, no copy is
     *             written and the original can be read as it is
     *
     * @throws PdfReadException when the PDF cannot be repaired safely
     */
    public function repair(string $source, string $target): int
    {
        $pdf = new PdfObjectReader($source);
        if ($pdf->isEncrypted()) {
            throw new PdfReadException('The PDF is encrypted.');
        }

        $changed = 0;
        $updates = [];
        foreach ($pdf->offsets() as $number => [, $generation]) {
            $stream = $pdf->smallStream($number, self::MAX_STREAM_BYTES);
            if ($stream === null) {
                continue;
            }
            $count = 0;
            $fixed = match (true) {
                str_contains($stream, 'begincmap') => $this->reverseLetters($stream, $count),
                str_contains($stream, '/ActualText') => $this->reverseActualText($stream, $count),
                default => $stream,
            };
            if ($count > 0) {
                $changed += $count;
                $updates[$number] = [$generation, $fixed];
            }
        }

        if ($updates !== []) {
            $this->writeUpdate($pdf, $source, $target, $updates);
        }

        return $changed;
    }

    /** Reverses every right-to-left mapping of two or more letters in a ToUnicode map. */
    public function reverseLetters(string $map, int &$count = 0): string
    {
        $map = (string) preg_replace_callback('~beginbfchar(.*?)endbfchar~s', function (array $block) use (&$count) {
            return 'beginbfchar'.preg_replace_callback('~(<[0-9A-Fa-f\s]+>\s*<)([0-9A-Fa-f\s]+)(>)~', function (array $m) use (&$count) {
                return $m[1].$this->reverse($m[2], $count).$m[3];
            }, $block[1]).'endbfchar';
        }, $map);

        return (string) preg_replace_callback('~beginbfrange(.*?)endbfrange~s', function (array $block) use (&$count) {
            $pattern = '~<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(?:<([0-9A-Fa-f\s]+)>|\[([^\]]*)\])~';

            return 'beginbfrange'.preg_replace_callback($pattern, function (array $m) use (&$count) {
                if (isset($m[4])) {
                    $list = preg_replace_callback('~<([0-9A-Fa-f\s]+)>~', function (array $item) use (&$count) {
                        return '<'.$this->reverse($item[1], $count).'>';
                    }, $m[4]);

                    return "<{$m[1]}> <{$m[2]}> [$list]";
                }

                return $this->reverseRange($m, $count);
            }, $block[1]).'endbfrange';
        }, $map);
    }

    /** Does the same for the letters a page states beside its glyphs. */
    public function reverseActualText(string $content, int &$count = 0): string
    {
        return (string) preg_replace_callback('~(/ActualText\s*<\s*FEFF)([0-9A-F\s]+)(>)~i', function (array $m) use (&$count) {
            return $m[1].$this->reverse($m[2], $count).$m[3];
        }, $content);
    }

    /**
     * In "<01> <03> <letters>" the last letter counts up through the range.
     * Reversed, it would no longer be last, so such a range is written out.
     *
     * @param  array<int, string>  $m
     */
    private function reverseRange(array $m, int &$count): string
    {
        $letters = $this->rightToLeft($m[3]);
        $length = hexdec($m[2]) - hexdec($m[1]) + 1;
        if ($letters === null || $length < 1 || $length > self::MAX_RANGE) {
            return $m[0];
        }
        $items = [];
        for ($i = 0; $i < $length; $i++) {
            $item = $letters;
            $item[count($item) - 1] += $i;
            $items[] = '<'.self::hex(array_reverse($item)).'>';
            $count++;
        }

        return "<{$m[1]}> <{$m[2]}> [".implode(' ', $items).']';
    }

    private function reverse(string $hex, int &$count): string
    {
        $letters = $this->rightToLeft($hex);
        if ($letters === null) {
            return $hex;
        }
        $count++;

        return self::hex(array_reverse($letters));
    }

    /** @return list<int>|null the letters, when there are several and all are right-to-left */
    private function rightToLeft(string $hex): ?array
    {
        $hex = (string) preg_replace('~\s+~', '', $hex);
        if (strlen($hex) < 8 || strlen($hex) % 4 !== 0) {
            return null;
        }
        $letters = array_map(static fn (string $unit): int => (int) hexdec($unit), str_split($hex, 4));
        foreach ($letters as $letter) {
            $rtl = ($letter >= 0x0590 && $letter <= 0x08FF) || ($letter >= 0xFB1D && $letter <= 0xFDFF)
                || ($letter >= 0xFE70 && $letter <= 0xFEFC);
            if (! $rtl) {
                return null;
            }
        }

        return $letters;
    }

    /** @param list<int> $letters */
    private static function hex(array $letters): string
    {
        return implode('', array_map(static fn (int $letter): string => sprintf('%04X', $letter), $letters));
    }

    /** @param array<int, array{int, string}> $updates object number => [generation, map] */
    private function writeUpdate(PdfObjectReader $pdf, string $source, string $target, array $updates): void
    {
        if (! @copy($source, $target)) {
            throw new PdfReadException('The working copy cannot be written.');
        }
        clearstatcache(true, $target);
        $start = (int) filesize($target);
        $body = "\n";
        $entries = [];
        ksort($updates);
        foreach ($updates as $number => [$generation, $map]) {
            $entries[$number] = [$start + strlen($body), $generation];
            $packed = (string) gzcompress($map);
            $body .= "$number $generation obj\n<< /Length ".strlen($packed)." /Filter /FlateDecode >>\nstream\n$packed\nendstream\nendobj\n";
        }

        $index = $start + strlen($body);
        $size = max($pdf->objectCount(), max(array_keys($updates)) + 1);
        $shared = $pdf->trailerEntries().' /Prev '.$pdf->startXref();
        if ($pdf->usesXrefStream()) {
            // Such a file must be updated with the same kind of index.
            $entries[$size] = [$index, 0];
            $rows = $sections = '';
            foreach ($entries as $number => [$offset, $generation]) {
                $rows .= pack('CJn', 1, $offset, $generation);
                $sections .= "$number 1 ";
            }
            $body .= "$size 0 obj\n<< /Type /XRef /Size ".($size + 1).' /W [1 8 2] /Index ['.trim($sections)."] $shared /Length "
                .strlen($rows)." >>\nstream\n$rows\nendstream\nendobj\n";
        } else {
            $body .= "xref\n";
            foreach ($entries as $number => [$offset, $generation]) {
                $body .= sprintf("%d 1\n%010d %05d n \n", $number, $offset, $generation);
            }
            $body .= "trailer\n<< /Size $size $shared >>\n";
        }
        $body .= "startxref\n$index\n%%EOF\n";

        if (@file_put_contents($target, $body, FILE_APPEND) !== strlen($body)) {
            @unlink($target);
            throw new PdfReadException('The working copy cannot be written.');
        }
    }
}
