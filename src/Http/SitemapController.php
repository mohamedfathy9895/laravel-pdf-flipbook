<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Carbon\CarbonImmutable;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** For search engines: every publication and article that everybody may read, the newest first. */
final class SitemapController
{
    /** The most that search engines accept in one file. */
    private const MOST = 50_000;

    public function __invoke(): StreamedResponse
    {
        return new StreamedResponse(static function (): void {
            echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
            $left = self::MOST;
            foreach (Publication::query()->public()->lazyByIdDesc(200) as $publication) {
                self::line($publication, $left);
                foreach ($publication->articles()->get() as $article) {
                    self::line($article->setRelation('publication', $publication), $left);
                }
                if ($left <= 0) {
                    break;
                }
            }
            echo "</urlset>\n";
        }, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private static function line(Publication|Article $item, int &$left): void
    {
        if ($left-- > 0) {
            $changed = CarbonImmutable::instance($item->updated_at)->utc()->toIso8601ZuluString();
            echo '<url><loc>', htmlspecialchars($item->url(), ENT_XML1 | ENT_QUOTES), "</loc><lastmod>$changed</lastmod></url>\n";
        }
    }
}
