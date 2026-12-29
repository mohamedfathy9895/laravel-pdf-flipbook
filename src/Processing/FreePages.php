<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use FlipbookKit\Compression\GhostscriptCompressor;
use FlipbookKit\Models\LeadForm;
use FlipbookKit\Models\Version;
use Illuminate\Contracts\Filesystem\Factory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Makes a PDF of the pages that can be read before a form is sent. Without it,
 * the form comes before the first page: see FlipbookKit\Http\Access::pages().
 */
final class FreePages
{
    private const TRIES = 3;

    public function __construct(private readonly Factory $disks, private readonly ?GhostscriptCompressor $ghostscript, private readonly LoggerInterface $log) {}

    public function available(): bool
    {
        return $this->ghostscript?->available() ?? false;
    }

    /** @return int how many were made */
    public function run(): int
    {
        $made = 0;
        foreach (LeadForm::query()->where('active', true)->where('required', true)->where('place', 'page')->where('free_pages', '>', 0)->lazyById(100) as $form) {
            // The latest as well, so that it is there when a new PDF goes online.
            foreach (array_filter([$form->publication->currentVersion, $form->publication->latestVersion]) as $version) {
                if ($this->wanted($version, $form->free_pages) && $this->available()) {
                    $made += (int) $this->make($version, $form->free_pages);
                }
            }
        }

        return $made;
    }

    private function wanted(Version $version, int $pages): bool
    {
        $version->refresh();

        return $version->status->value === 'ready' && $version->page_count > $pages && $version->preview_pages !== $pages
            // Tried again when another number is wanted.
            && ($version->preview_tried !== $pages || $version->preview_tries < self::TRIES);
    }

    private function make(Version $version, int $pages): bool
    {
        $version->forceFill(['preview_tries' => $version->preview_tried === $pages ? $version->preview_tries + 1 : 1, 'preview_tried' => $pages])->save();
        $disk = $this->disks->disk($version->disk);
        $folder = new WorkFolder;
        try {
            $file = $folder->path('preview.pdf');
            if (! $this->ghostscript->firstPages($folder->open($disk, $version->web_path ?? $version->original_path), $file, $pages)) {
                throw new StepFailed('preview', 'Ghostscript could not take the first pages out of the PDF.');
            }
            // Another name each time, so that ranges of two files are never mixed.
            $path = $folder->save($disk, $file, $version->pathFor('preview-'.bin2hex(random_bytes(6)).'.pdf'));
            $old = $version->preview_path;
            $version->forceFill(['preview_path' => $path, 'preview_pages' => $pages, 'preview_bytes' => filesize($file)])->save();
            if ($old !== null) {
                $disk->delete($old);
            }

            return true;
        } catch (Throwable $e) {
            $this->log->warning('The free pages of a PDF could not be made.', ['version' => $version->id, 'reason' => $e->getMessage()]);

            return false;
        } finally {
            $folder->remove();
        }
    }
}
