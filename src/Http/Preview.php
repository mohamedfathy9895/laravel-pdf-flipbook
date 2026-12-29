<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Carbon\CarbonImmutable;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Quote;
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
        /** @var array<string, mixed> for search engines: https://schema.org */
        public readonly array $data,
        /** Where programs learn how to embed it. */
        public readonly ?string $oembed,
    ) {}

    public static function of(Version $version, ?Article $article, ?Quote $quote = null, bool $embeds = false): self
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
            $quote === null ? $article?->excerpt : "“{$quote->text}”",
            $image,
            $own !== null ? $article->share_path !== null : $version->share_path !== null,
            $article?->author,
            $article !== null,
            self::data($publication, $article, $image),
            $embeds ? route('flipbook.oembed', ['url' => $article?->url() ?? $publication->url()]) : null,
        );
    }

    /** @return array<string, mixed> */
    private static function data(Publication $publication, ?Article $article, ?string $image): array
    {
        $date = static fn (int $time): string => CarbonImmutable::createFromTimestampUTC($time)->toIso8601ZuluString();
        $publisher = ['@type' => 'Organization', 'name' => (string) (config('flipbook.reader.name') ?: config('app.name')), 'url' => url('/')];
        $issue = ['@type' => 'PublicationIssue', 'name' => $publication->title, 'url' => $publication->url()];
        $common = array_filter(['isAccessibleForFree' => $publication->leadForm?->freePages() === null ? null : 'False', 'image' => $image, 'datePublished' => $date((int) $publication->published_at), 'publisher' => $publisher]);
        if ($article === null) {
            return ['@context' => 'https://schema.org'] + $issue + $common;
        }

        return ['@context' => 'https://schema.org', '@type' => 'Article'] + array_filter([
            'headline' => $article->title, 'url' => $article->url(), 'mainEntityOfPage' => $article->url(),
            'description' => $article->excerpt, 'articleSection' => $article->section,
            'author' => $article->author === null ? null : ['@type' => 'Person', 'name' => $article->author],
            'pageStart' => $article->first_page, 'pageEnd' => $article->last_page,
        ]) + $common + ['dateModified' => $date(max((int) $publication->published_at, $article->updated_at->getTimestamp())), 'isPartOf' => $issue];
    }
}
