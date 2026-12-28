<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Support;

/** Writes a PDF whose pages each hold one uncompressed photo far sharper than a screen needs. */
final class PhotoPdf
{
    public static function save(string $path, int $pages = 2, int $pixels = 900): string
    {
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        $add = function (int $number, string $body) use (&$pdf, &$offsets): void {
            $offsets[$number] = strlen($pdf);
            $pdf .= "$number 0 obj\n$body\nendobj\n";
        };
        $kids = [];
        $add(1, '<< /Type /Catalog /Pages 2 0 R >>');
        for ($p = 0; $p < $pages; $p++) {
            $n = 3 + $p * 3;
            $kids[] = "$n 0 R";
            $row = '';
            for ($x = 0; $x < $pixels; $x++) {
                $row .= chr(($x * 7 + $p * 50) % 256).chr(($x >> 2) % 256).chr(200 - $p * 40);
            }
            $data = str_repeat($row, $pixels);
            $add($n, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 144 144] /Resources << /XObject << /I '.($n + 1).' 0 R >> >> /Contents '.($n + 2).' 0 R >>');
            $add($n + 1, "<< /Type /XObject /Subtype /Image /Width $pixels /Height $pixels /ColorSpace /DeviceRGB /BitsPerComponent 8 /Length ".strlen($data)." >>\nstream\n$data\nendstream");
            $add($n + 2, "<< /Length 27 >>\nstream\n144 0 0 144 0 0 cm /I Do   \nendstream");
        }
        $add(2, '<< /Type /Pages /Kids ['.implode(' ', $kids)."] /Count $pages >>");
        ksort($offsets);
        $index = strlen($pdf);
        $size = count($offsets) + 1;
        $pdf .= "xref\n0 $size\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        file_put_contents($path, $pdf."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$index\n%%EOF\n");

        return $path;
    }
}
