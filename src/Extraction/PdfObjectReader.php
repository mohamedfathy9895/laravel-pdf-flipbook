<?php

declare(strict_types=1);

namespace FlipbookKit\Extraction;

/**
 * Reads the object index (cross-reference data) of a PDF and small streams
 * from it, without loading the whole file into memory.
 *
 * It understands classic tables, cross-reference streams and hybrids of both.
 * Anything it does not understand raises PdfReadException; it never guesses.
 */
final class PdfObjectReader
{
    /** Index data larger than this is refused rather than unpacked. */
    private const MAX_INDEX_BYTES = 64 * 1024 * 1024;

    private const MAX_OBJECTS = 5_000_000;

    /** @var resource */
    private $handle;

    private int $size;

    /** @var array<int, array{int, int}> object number => [file offset, generation] */
    private array $offsets = [];

    /** @var array<int, true> object numbers already settled by a newer section */
    private array $settled = [];

    private string $trailer = '';

    private int $startXref;

    private bool $usesXrefStream = false;

    public function __construct(string $path)
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new PdfReadException('The PDF cannot be opened.');
        }
        $this->handle = $handle;
        $this->size = (int) (fstat($handle)['size'] ?? 0);
        $this->readIndex();
    }

    public function __destruct()
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /** @return array<int, array{int, int}> */
    public function offsets(): array
    {
        return $this->offsets;
    }

    public function startXref(): int
    {
        return $this->startXref;
    }

    public function usesXrefStream(): bool
    {
        return $this->usesXrefStream;
    }

    public function isEncrypted(): bool
    {
        return preg_match('~/Encrypt\b~', $this->trailer) === 1;
    }

    public function objectCount(): int
    {
        return preg_match('~/Size\s+(\d+)~', $this->trailer, $m) ? (int) $m[1] : 0;
    }

    /** The trailer entries an update must repeat: /Root, /Info and /ID. */
    public function trailerEntries(): string
    {
        $entries = [];
        foreach (['Root', 'Info'] as $key) {
            if (preg_match('~/'.$key.'\s+(\d+\s+\d+\s+R)~', $this->trailer, $m)) {
                $entries[] = "/$key {$m[1]}";
            }
        }
        if (preg_match('~/ID\s*(\[\s*<[0-9A-Fa-f\s]*>\s*<[0-9A-Fa-f\s]*>\s*\])~', $this->trailer, $m)) {
            $entries[] = '/ID '.$m[1];
        }

        return implode(' ', $entries);
    }

    /**
     * The unpacked content of a stream object, or null when the object is not
     * a stream, is larger than $maxBytes, or is packed in a way not handled.
     */
    public function smallStream(int $number, int $maxBytes): ?string
    {
        [$offset, $generation] = $this->offsets[$number] ?? [null, 0];
        if ($offset === null) {
            return null;
        }
        $head = $this->read($offset, 4096);
        if (! preg_match('~^\s*'.$number.'\s+'.$generation.'\s+obj\b~', $head)) {
            throw new PdfReadException("Object $number is not where the PDF says it is.");
        }
        $dictEnd = $this->streamKeyword($head);
        if ($dictEnd === null) {
            return null;
        }
        [$dictionary, $dataStart] = $dictEnd;
        if (preg_match('~/(?:Subtype\s*/(?:Image|Form)|Type\s*/(?:ObjStm|XRef|XObject|Metadata))\b~', $dictionary)) {
            return null;
        }

        $length = $this->streamLength($dictionary);
        if ($length === null || $length > $maxBytes) {
            return null;
        }

        return $this->unpack($dictionary, $this->read($offset + $dataStart, $length), $maxBytes);
    }

    private function readIndex(): void
    {
        $tail = $this->read(max(0, $this->size - 2048), 2048);
        if (! preg_match_all('~startxref\s+(\d+)~', $tail, $m)) {
            throw new PdfReadException('The PDF has no object index.');
        }
        $this->startXref = (int) end($m[1]);

        $queue = [$this->startXref];
        $seen = [];
        while ($queue) {
            $position = array_shift($queue);
            if (isset($seen[$position])) {
                continue;
            }
            $seen[$position] = true;
            if ($position < 0 || $position >= $this->size) {
                throw new PdfReadException('The PDF object index points outside the file.');
            }

            $isTable = str_starts_with(ltrim($this->read($position, 32)), 'xref');
            $dictionary = $isTable ? $this->readTable($position) : $this->readXrefStream($position);
            if ($this->trailer === '') {
                $this->trailer = $dictionary;
                $this->usesXrefStream = ! $isTable;
            }
            // In a hybrid file the extra stream ranks before the older sections.
            if ($isTable && preg_match('~/XRefStm\s+(\d+)~', $dictionary, $x)) {
                $queue[] = (int) $x[1];
            }
            if (preg_match('~/Prev\s+(\d+)~', $dictionary, $p)) {
                $queue[] = (int) $p[1];
            }
        }
    }

    private function readTable(int $position): string
    {
        fseek($this->handle, $position);
        do {
            $line = fgets($this->handle, 256);
        } while ($line !== false && trim($line) === '');
        $rest = trim(substr(ltrim((string) $line), 4));

        while (true) {
            $line = $rest !== '' ? $rest : fgets($this->handle, 256);
            $rest = '';
            if ($line === false) {
                throw new PdfReadException('The PDF object index is cut short.');
            }
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, 'trailer')) {
                $at = ftell($this->handle) - 256;
                $chunk = $this->read(max($position, $at), 65536);
                $from = strpos($chunk, 'trailer');
                $to = strpos($chunk, 'startxref', (int) $from);

                return substr($chunk, (int) $from, $to === false ? null : $to - (int) $from);
            }
            if (! preg_match('~^(\d+)\s+(\d+)$~', $line, $m) || (int) $m[2] > self::MAX_OBJECTS) {
                throw new PdfReadException('The PDF object index is damaged.');
            }
            for ($i = 0, $number = (int) $m[1]; $i < (int) $m[2]; $i++, $number++) {
                $entry = fgets($this->handle, 64);
                if ($entry === false || ! preg_match('~^\s*(\d{1,10})\s+(\d{1,5})\s+([nf])~', $entry, $e)) {
                    throw new PdfReadException('The PDF object index is damaged.');
                }
                $this->settle($number, $e[3] === 'n' ? [(int) $e[1], (int) $e[2]] : null);
            }
        }
    }

    private function readXrefStream(int $position): string
    {
        $head = $this->read($position, 8192);
        $found = $this->streamKeyword($head);
        if ($found === null || ! preg_match('~/Type\s*/XRef\b~', $found[0])) {
            throw new PdfReadException('The PDF object index is damaged.');
        }
        [$dictionary, $dataStart] = $found;
        // The length of an index stream is always written directly.
        if (! preg_match('~/Length\s+(\d+)(?!\s+\d+\s+R)~', $dictionary, $m)
            || ! preg_match('~/W\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s*\]~', $dictionary, $w)) {
            throw new PdfReadException('The PDF object index is damaged.');
        }
        $data = $this->unpack($dictionary, $this->read($position + $dataStart, (int) $m[1]), self::MAX_INDEX_BYTES);
        if ($data === null) {
            throw new PdfReadException('The PDF object index cannot be unpacked.');
        }

        [$a, $b, $c] = [(int) $w[1], (int) $w[2], (int) $w[3]];
        $width = $a + $b + $c;
        if ($width < 1 || max($a, $b, $c) > 8) {
            throw new PdfReadException('The PDF object index is damaged.');
        }
        $ranges = preg_match('~/Index\s*\[([\d\s]+)\]~', $dictionary, $m)
            ? array_map('intval', preg_split('~\s+~', trim($m[1])) ?: [])
            : [0, preg_match('~/Size\s+(\d+)~', $dictionary, $s) ? (int) $s[1] : 0];

        $at = 0;
        foreach (array_chunk($ranges, 2) as $range) {
            for ($i = 0; $i < ($range[1] ?? 0) && $at + $width <= strlen($data); $i++, $at += $width) {
                $type = $a === 0 ? 1 : self::number(substr($data, $at, $a));
                $second = self::number(substr($data, $at + $a, $b));
                $third = self::number(substr($data, $at + $a + $b, $c));
                // Type 2 objects sit inside other streams. They are never
                // streams themselves, so they are settled and left out.
                $this->settle($range[0] + $i, $type === 1 ? [$second, $third] : null);
            }
        }

        return $dictionary;
    }

    /** @param array{int, int}|null $entry */
    private function settle(int $number, ?array $entry): void
    {
        if (isset($this->settled[$number])) {
            return;
        }
        $this->settled[$number] = true;
        if ($entry !== null && $entry[0] > 0) {
            $this->offsets[$number] = $entry;
        }
    }

    /** @return array{string, int}|null the dictionary, and where the data starts */
    private function streamKeyword(string $head): ?array
    {
        if (! preg_match('~>>\s*stream(\r\n|\n|\r)~', $head, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $dictionary = substr($head, 0, $m[0][1] + 2);
        if (str_contains($dictionary, 'endobj')) {
            return null;                        // the keyword belongs to a later object
        }

        return [$dictionary, $m[0][1] + strlen($m[0][0])];
    }

    private function streamLength(string $dictionary): ?int
    {
        if (preg_match('~/Length\s+(\d+)\s+(\d+)\s+R~', $dictionary, $m)) {
            $offset = $this->offsets[(int) $m[1]][0] ?? null;

            return $offset !== null && preg_match('~^\s*\d+\s+\d+\s+obj\s+(\d+)~', $this->read($offset, 128), $n)
                ? (int) $n[1] : null;
        }

        return preg_match('~/Length\s+(\d+)~', $dictionary, $m) ? (int) $m[1] : null;
    }

    private function unpack(string $dictionary, string $data, int $maxBytes): ?string
    {
        if (! preg_match('~/Filter\s*(\[[^\]]*\]|/\w+)~', $dictionary, $m)) {
            return $data;
        }
        preg_match_all('~/(\w+)~', $m[1], $filters);
        if ($filters[1] !== ['FlateDecode'] && $filters[1] !== ['Fl']) {
            return $filters[1] === [] ? $data : null;
        }
        $plain = @gzuncompress($data, $maxBytes);
        if ($plain === false) {
            return null;
        }

        return preg_match('~/Predictor\s+(\d+)~', $dictionary, $p) && (int) $p[1] > 1
            ? $this->undoPredictor($plain, (int) $p[1], $dictionary)
            : $plain;
    }

    /** PNG row prediction, which index streams nearly always use. */
    private function undoPredictor(string $data, int $predictor, string $dictionary): ?string
    {
        if ($predictor < 10) {
            return null;
        }
        $columns = preg_match('~/Columns\s+(\d+)~', $dictionary, $m) ? max(1, (int) $m[1]) : 1;
        $previous = array_fill(0, $columns, 0);
        $out = '';
        foreach (str_split($data, $columns + 1) as $row) {
            if (strlen($row) !== $columns + 1) {
                break;
            }
            $bytes = array_values((array) unpack('C*', $row));
            $type = array_shift($bytes);
            foreach ($bytes as $i => $byte) {
                $left = $i > 0 ? $bytes[$i - 1] : 0;
                $up = $previous[$i];
                $corner = $i > 0 ? $previous[$i - 1] : 0;
                $bytes[$i] = ($byte + match ($type) {
                    0 => 0,
                    1 => $left,
                    2 => $up,
                    3 => intdiv($left + $up, 2),
                    4 => self::paeth($left, $up, $corner),
                    default => throw new PdfReadException('The PDF object index is damaged.'),
                }) & 0xFF;
            }
            $out .= pack('C*', ...$bytes);
            $previous = $bytes;
        }

        return $out;
    }

    private static function paeth(int $left, int $up, int $corner): int
    {
        $estimate = $left + $up - $corner;
        [$a, $b, $c] = [abs($estimate - $left), abs($estimate - $up), abs($estimate - $corner)];

        return $a <= $b && $a <= $c ? $left : ($b <= $c ? $up : $corner);
    }

    private static function number(string $bytes): int
    {
        $value = 0;
        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $value = ($value << 8) | ord($bytes[$i]);
        }

        return $value;
    }

    private function read(int $offset, int $length): string
    {
        if ($length < 1 || $offset < 0) {
            return '';
        }
        fseek($this->handle, $offset);

        return (string) stream_get_contents($this->handle, $length);
    }
}
