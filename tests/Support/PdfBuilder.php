<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Support;

/**
 * Writes small PDFs for the tests. Each glyph of the test font stands for the
 * letters given in $glyphs, as in an Arabic font with joined letters.
 */
final class PdfBuilder
{
    /** @var list<list<array{0: float, 1: float, 2: string, 3?: string}>> */
    private array $pages = [];

    /** @var list<string> */
    private array $entries = [];

    /** @param array<string, string> $glyphs character code => letters */
    public function __construct(private readonly array $glyphs = []) {}

    /**
     * @param  list<array{0: float, 1: float, 2: string, 3?: string}>  $words x, y from the bottom, codes in drawing order, and /ActualText
     * @param  string  $entries more for the page itself, such as /Rotate 90
     */
    public function page(array $words, string $entries = ''): self
    {
        $this->entries[] = $entries;
        $this->pages[] = $words;

        return $this;
    }

    public function save(string $path, bool $xrefStream = false, string $trailer = ''): string
    {
        $map = "begincmap\n1 begincodespacerange\n<00> <FF>\nendcodespacerange\n".count($this->glyphs)." beginbfchar\n";
        foreach ($this->glyphs as $code => $letters) {
            $map .= sprintf("<%02X> <%s>\n", ord((string) $code), strtoupper(bin2hex(mb_convert_encoding($letters, 'UTF-16BE', 'UTF-8'))));
        }
        $map .= "endbfchar\nendcmap\n";

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding'.($this->glyphs ? ' /ToUnicode 4 0 R' : '').' >>',
            4 => $this->stream($map),
        ];
        $kids = [];
        foreach ($this->pages as $i => $words) {
            $page = 5 + $i * 2;
            $content = '';
            foreach ($words as $word) {
                [$x, $y, $codes] = $word;
                $show = "($codes) Tj";
                if (isset($word[3])) {
                    $letters = strtoupper(bin2hex(mb_convert_encoding($word[3], 'UTF-16BE', 'UTF-8')));
                    $show = "/Span<</ActualText <FEFF$letters> >> BDC $show EMC";
                }
                $content .= "BT /F1 12 Tf $x $y Td $show ET\n";
            }
            $kids[] = "$page 0 R";
            $objects[$page] = '<< /Type /Page '.$this->entries[$i].' /Parent 2 0 R /MediaBox [0 0 600 800] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($page + 1).' 0 R >>';
            $objects[$page + 1] = $this->stream($content);
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.5\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "$number 0 obj\n$body\nendobj\n";
        }
        $index = strlen($pdf);
        $size = count($objects) + 1;
        if ($xrefStream) {
            $offsets[$size] = $index;
            $rows = "\0".pack('CNn', 0, 0, 65535);
            $previous = substr($rows, 1);
            // PNG "up" prediction, as real programs write it.
            foreach ($offsets as $offset) {
                $row = pack('CNn', 1, $offset, 0);
                $rows .= "\2";
                for ($i = 0; $i < 7; $i++) {
                    $rows .= chr((ord($row[$i]) - ord($previous[$i])) & 0xFF);
                }
                $previous = $row;
            }
            $pdf .= "$size 0 obj\n".$this->stream($rows, '/Type /XRef /W [1 4 2] /Size '.($size + 1)." /Root 1 0 R /DecodeParms << /Predictor 12 /Columns 7 >> $trailer")."\nendobj\n";
        } else {
            $pdf .= "xref\n0 $size\n0000000000 65535 f \n";
            foreach ($offsets as $offset) {
                $pdf .= sprintf("%010d 00000 n \n", $offset);
            }
            $pdf .= "trailer\n<< /Size $size /Root 1 0 R $trailer >>\n";
        }
        file_put_contents($path, $pdf."startxref\n$index\n%%EOF\n");

        return $path;
    }

    private function stream(string $data, string $entries = ''): string
    {
        $packed = (string) gzcompress($data);

        return "<< $entries /Filter /FlateDecode /Length ".strlen($packed)." >>\nstream\n$packed\nendstream";
    }
}
