<?php

declare(strict_types=1);

namespace FlipbookKit\Compression;

use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Makes print PDFs light enough for the web with Ghostscript.
 *
 * Photos are resampled and saved as JPEG. Text and vector artwork stay sharp,
 * and colours are left as they are: Ghostscript's plain "/ebook" preset turns
 * CMYK into RGB and deep blacks into grey.
 */
final class GhostscriptCompressor implements Compressor
{
    private ?bool $available = null;

    public function __construct(
        private readonly string $binary = 'gs',
        private readonly int $threshold = 20 * 1024 * 1024,
        private readonly int $dpi = 150,
        private readonly int $quality = 75,
        private readonly float $timeout = 600,
    ) {
        if ($dpi < 36 || $dpi > 1200 || $quality < 1 || $quality > 100) {
            throw new InvalidArgumentException('Use 36 to 1200 dpi and a JPEG quality of 1 to 100.');
        }
    }

    public function available(): bool
    {
        return $this->available ??= $this->run(['--version'], 15)[0] === 0;
    }

    public function compress(string $source, string $target): Result
    {
        $before = (int) filesize($source);
        if ($before <= $this->threshold) {
            return new Result(Outcome::BelowThreshold, $before, $before);
        }
        if (! $this->available()) {
            return new Result(Outcome::ToolMissing, $before, $before);
        }

        [$code, , $error] = $this->run([
            '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.6', '-dPDFSETTINGS=/ebook',
            '-sColorConversionStrategy=LeaveColorUnchanged',
            '-dDownsampleColorImages=true', '-dDownsampleGrayImages=true',
            "-dColorImageResolution={$this->dpi}", "-dGrayImageResolution={$this->dpi}", '-dMonoImageResolution=300',
            '-dColorImageDownsampleThreshold=1.1', '-dGrayImageDownsampleThreshold=1.1',
            '-dPassThroughJPEGImages=false',
            '-dAutoFilterColorImages=false', '-sColorImageFilter=DCTEncode',
            '-dAutoFilterGrayImages=false', '-sGrayImageFilter=DCTEncode',
            "-dJPEGQ={$this->quality}", '-dDetectDuplicateImages=true', '-dAutoRotatePages=/None',
            '-dSAFER', '-dNOPAUSE', '-dBATCH', '-dQUIET',
            '-sOutputFile='.$this->outputPath($target), $this->inputPath($source),
        ], $this->timeout);

        clearstatcache(true, $target);
        $after = is_file($target) ? (int) filesize($target) : 0;
        $keep = function (Outcome $why, ?int $pages = null, string $detail = '') use ($target, $before): Result {
            if (is_file($target)) {
                unlink($target);
            }

            return new Result($why, $before, $before, $pages, mb_substr(mb_scrub(trim($detail)), 0, 500));
        };

        if ($code !== 0 || $after === 0) {
            return $keep($code === null ? Outcome::TimedOut : Outcome::ToolFailed, null, $error);
        }
        if ($after >= $before) {
            return $keep(Outcome::NotSmaller);
        }
        $pages = $this->pageCount($source);
        $pagesAfter = $this->pageCount($target);
        if ($pages === null || $pagesAfter === null) {
            return $keep(Outcome::PagesUnknown, $pages);
        }
        if ($pages !== $pagesAfter) {
            return $keep(Outcome::PagesChanged, $pages, "$pages pages became $pagesAfter.");
        }

        return new Result(Outcome::Compressed, $before, $after, $pages);
    }

    /** Number of pages, or null when it cannot be told. */
    public function pageCount(string $pdf): ?int
    {
        $pdf = $this->inputPath($pdf);
        // The name is passed as a value, never as program text, and the file is
        // the only one Ghostscript may read.
        [$code, $output] = $this->run([
            '-q', '-dNODISPLAY', '-dSAFER', '--permit-file-read='.$pdf, '-sPdf='.$pdf,
            '-c', 'Pdf (r) file runpdfbegin pdfpagecount = quit',
        ], 120);

        return $code === 0 && ctype_digit($count = trim($output)) && (int) $count > 0 ? (int) $count : null;
    }

    /** Draws page 1 as a JPEG in $target. */
    public function renderCover(string $pdf, string $target, int $dpi = 150): bool
    {
        [$code] = $this->run([
            '-sDEVICE=jpeg', "-r$dpi", '-dJPEGQ=92', '-dFirstPage=1', '-dLastPage=1', '-dUseCropBox',
            '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', '-dSAFER', '-dNOPAUSE', '-dBATCH', '-dQUIET',
            '-sOutputFile='.$this->outputPath($target), $this->inputPath($pdf),
        ], 120);
        clearstatcache(true, $target);
        if ($code === 0 && is_file($target) && filesize($target) > 0) {
            return true;
        }
        if (is_file($target)) {
            unlink($target);
        }

        return false;
    }

    /** A PDF of the first pages, with nothing of the others in it. */
    public function firstPages(string $pdf, string $target, int $pages): bool
    {
        [$code] = $this->run([
            '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.6', '-sColorConversionStrategy=LeaveColorUnchanged', '-dAutoRotatePages=/None',
            // Attached files and the table of contents may tell what comes later.
            '-dPreserveEmbeddedFiles=false', '-dNO_PDFMARK_OUTLINES=true', '-dFirstPage=1', "-dLastPage=$pages",
            '-dSAFER', '-dNOPAUSE', '-dBATCH', '-dQUIET', '-sOutputFile='.$this->outputPath($target), $this->inputPath($pdf),
        ], $this->timeout);
        clearstatcache(true, $target);

        return $code === 0 && is_file($target) && $this->pageCount($target) === $pages;
    }

    /** A full path, so that a name cannot be taken for an option. */
    private function inputPath(string $path): string
    {
        $real = realpath($path);
        if ($real === false || ! is_file($real)) {
            throw new InvalidArgumentException('The PDF does not exist.');
        }

        return str_replace('\\', '/', $real);
    }

    /** Ghostscript gives "%" and "|" in output names a special meaning. */
    private function outputPath(string $path): string
    {
        $folder = realpath(dirname($path));
        if ($folder === false || strpbrk($path, '%|') !== false) {
            throw new InvalidArgumentException('Ghostscript cannot write to this path.');
        }

        return str_replace('\\', '/', $folder).'/'.basename($path);
    }

    /**
     * @param  list<string>  $arguments
     * @return array{?int, string, string} exit code (null after a timeout), output, errors
     */
    private function run(array $arguments, float $timeout): array
    {
        try {
            $process = new Process([$this->binary, ...$arguments], timeout: $timeout);
            $process->run();

            return [$process->getExitCode() ?? 1, $process->getOutput(), $process->getErrorOutput().$process->getOutput()];
        } catch (ProcessTimedOutException) {
            return [null, '', 'Stopped after '.$timeout.' seconds.'];
        } catch (\Throwable $e) {
            return [127, '', $e->getMessage()];
        }
    }
}
