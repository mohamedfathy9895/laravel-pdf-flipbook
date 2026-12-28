<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use FlipbookKit\Compression\Compressor;
use FlipbookKit\Compression\Outcome;
use FlipbookKit\Extraction\PopplerExtractor;
use FlipbookKit\Limits\PdfInspector;
use FlipbookKit\Models\Page;
use FlipbookKit\Models\Version;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Psr\Log\LoggerInterface;

/**
 * The work of each step. A step returns what to save on the version, and may be
 * run again at any time: files and pages are replaced, never added twice.
 *
 * A missing program is not a failure. The step leaves its result empty, and the
 * publisher's browser can supply it (see BrowserSupplied).
 */
final class Steps
{
    public function __construct(
        private readonly Factory $disks,
        private readonly PdfInspector $inspector,
        private readonly PopplerExtractor $extractor,
        private readonly Compressor $compressor,
        private readonly CoverRenderer $covers,
        private readonly LoggerInterface $log,
    ) {}

    /** @return array<string, mixed> */
    public function run(Step $step, Version $version, Claim $claim): array
    {
        $disk = $this->disks->disk($version->disk);
        $folder = new WorkFolder;
        try {
            return match ($step) {
                Step::Check => $this->check($version, $disk, $folder),
                Step::Text => $this->text($version, $disk, $folder, $claim),
                Step::Compress => $this->compress($version, $disk, $folder),
                Step::Cover => $this->cover($version, $disk, $folder),
                Step::Share => $this->share($version, $disk, $folder),
            };
        } finally {
            $folder->remove();
        }
    }

    /** @return array<string, mixed> */
    private function check(Version $version, Filesystem $disk, WorkFolder $folder): array
    {
        $pages = $this->inspector->inspect($folder->open($disk, $version->original_path)) ?? $version->page_count;
        if ($pages !== null) {
            $this->inspector->checkPages($pages);
        }

        return ['page_count' => $pages];
    }

    /** @return array<string, mixed> */
    private function text(Version $version, Filesystem $disk, WorkFolder $folder, Claim $claim): array
    {
        if (! $this->extractor->available()) {
            return [];
        }
        $count = 0;
        [$from, $to] = [Step::Text->startsAt(), Step::Compress->startsAt()];
        foreach ($this->extractor->pages($folder->open($disk, $version->original_path)) as $page) {
            Page::store($version, $page);
            $count++;
            $claim->progress($from + (int) (($to - $from) * min(1, $count / max(1, (int) $version->page_count))));
        }
        $version->pages()->where('number', '>', $count)->delete();

        return ['text_source' => 'server', 'page_count' => $version->page_count ?? ($count ?: null)];
    }

    /** @return array<string, mixed> */
    private function compress(Version $version, Filesystem $disk, WorkFolder $folder): array
    {
        $result = $this->compressor->compress($folder->open($disk, $version->original_path), $target = $folder->path('web.pdf'));
        if (in_array($result->outcome, [Outcome::ToolFailed, Outcome::TimedOut], true)) {
            $this->log->warning('A PDF was kept uncompressed.', ['version' => $version->id, 'reason' => $result->detail]);
        }

        return [
            'compression' => $result->outcome,
            'web_path' => $result->compressed() ? $folder->save($disk, $target, $version->pathFor('web.pdf')) : null,
            'web_bytes' => $result->compressed() ? $result->after : null,
        ];
    }

    /** @return array<string, mixed> */
    private function cover(Version $version, Filesystem $disk, WorkFolder $folder): array
    {
        if (! $this->covers->available()) {
            return [];
        }
        $first = $version->pages()->where('number', 1)->first(['width', 'height']);
        $points = $first === null ? null : max($first->width, $first->height);
        if (! $this->covers->render($folder->open($disk, $version->original_path), $target = $folder->path('cover.jpg'), $points)) {
            throw new StepFailed('cover', 'Neither Ghostscript nor Poppler could draw page 1.');
        }

        return ['cover_path' => $folder->save($disk, $target, $version->pathFor('cover.jpg'))];
    }

    /** @return array<string, mixed> */
    private function share(Version $version, Filesystem $disk, WorkFolder $folder): array
    {
        // Read again: the browser may have sent a cover since the step began.
        $cover = Version::query()->whereKey($version->id)->value('cover_path');
        if ($cover === null || ! ShareImage::available()) {
            return [];
        }
        ShareImage::make($folder->open($disk, $cover), $target = $folder->path('share.jpg'));

        return ['share_path' => $folder->save($disk, $target, $version->pathFor('share.jpg'))];
    }
}
