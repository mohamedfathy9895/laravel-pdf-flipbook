<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\ShortLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tells other programs how to show a link to a publication: https://oembed.com. Only what everybody may read exists here. */
final class OembedController
{
    private const SMALLEST = 200;

    public function __invoke(Request $request, Embedding $embedding): JsonResponse
    {
        abort_unless($request->query('format', 'json') === 'json', 501);
        $address = $request->query('url');
        $found = $embedding->isAllowed() && is_string($address) ? $this->find($address) : null;
        abort_if($found === null, 404);
        [$publication, $article, $query] = $found;
        $width = $this->most($request, 'maxwidth', Embedding::WIDTH);
        $height = min($this->most($request, 'maxheight', Embedding::HEIGHT), max(self::SMALLEST, (int) round($width * Embedding::HEIGHT / Embedding::WIDTH)));
        $version = $publication->currentVersion;
        $title = $article->title ?? $publication->title;

        return new JsonResponse(array_filter([
            'version' => '1.0', 'type' => 'rich', 'title' => $title, 'author_name' => $article?->author,
            'provider_name' => (string) (config('flipbook.reader.name') ?: config('app.name')), 'provider_url' => url('/'), 'cache_age' => 3600,
            'width' => $width, 'height' => $height,
            'html' => Embedding::frame(($article?->url() ?? $publication->url()).$query, $title, $width, $height),
        ], static fn (mixed $value): bool => $value !== null)
            // The three belong together.
            + ($version->share_path === null ? [] : [
                'thumbnail_url' => route('flipbook.files', ['version' => $version->id, 'file' => 'share.jpg']), 'thumbnail_width' => 1200, 'thumbnail_height' => 630,
            ]), 200, ['Access-Control-Allow-Origin' => '*']);
    }

    /** @return array{Publication, Article|null, string}|null what the address leads to, with the page in it */
    private function find(string $address): ?array
    {
        $plain = static fn (string $url): string => (string) preg_replace('~^https?://~i', '', $url);
        [$path, $query] = explode('?', explode('#', $plain($address))[0], 2) + [1 => ''];
        $of = static function (string $route, string $name) use ($plain, $path): ?array {
            $start = substr($plain(route($route, [$name => 'x'])), 0, -1);

            return str_starts_with($path, $start) ? explode('/', rtrim(rawurldecode(substr($path, strlen($start))), '/')) : null;
        };
        $names = $of('flipbook.short', 'code');
        if ($names !== null && count($names) === 1) {
            $link = ShortLink::query()->where('code', strtolower($names[0]))->first();

            return $link === null || $link->publication?->isPublic() !== true ? null : $this->find($link->target());
        }
        $names = $of('flipbook.read', 'publication');
        if ($names === null || count($names) > 2) {
            return null;
        }
        $publication = Publication::findByAddress($names[0]);
        if ($publication?->isPublic() !== true || $publication->currentVersion === null) {
            return null;
        }
        $article = isset($names[1]) ? Article::findByAddress($names[1], $publication->id)?->setRelation('publication', $publication) : null;
        if (isset($names[1]) && $article === null) {
            return null;
        }
        parse_str($query, $asked);
        $page = filter_var($asked['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return [$publication, $article, $page === false ? '' : "?page=$page"];
    }

    private function most(Request $request, string $name, int $usual): int
    {
        $most = filter_var($request->query($name), FILTER_VALIDATE_INT);

        return $most === false ? $usual : max(self::SMALLEST, min($most, $usual));
    }
}
