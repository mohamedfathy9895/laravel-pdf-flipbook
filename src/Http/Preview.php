<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Article;
use FlipbookKit\Models\Version;

/** What other sites show of a link, from tags in the page: see resources/views/preview.blade.php. */
final class Preview
{
    private function __construct(
        public readonly string $title,
        public readonly string $url,
        public readonly string $site,
        public readonly ?string $description,
        public readonly ?string $image,
        /** Whether the image is one of ours with 1200 x 630 pixels. */
        public readonly bool $wide,
        public readonly ?string $author,
        public readonly bool $article,
    ) {}

    public static function of(Version $version, ?Article $article): self
    {
        $publication = $version->publication;
        $own = $article?->pictureUrl('share.jpg');
        $file = $version->share_path !== null ? 'share.jpg' : 'cover.jpg';
        $image = $own ?? ($version->cover_path === null ? null
            : route('flipbook.files', ['version' => $version->id, 'file' => $file]));

        return new self(
            $article->title ?? $publication->title,
            $article?->url() ?? $publication->url(),
            (string) (config('flipbook.reader.name') ?: config('app.name')),
            $article?->excerpt,
            $image,
            $own !== null ? $article->share_path !== null : $version->share_path !== null,
            $article?->author,
            $article !== null,
        );
    }
}
