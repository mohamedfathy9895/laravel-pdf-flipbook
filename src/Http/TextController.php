<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Models\Page;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Quote;
use FlipbookKit\Models\ShortLink;
use FlipbookKit\Models\Version;
use FlipbookKit\Reading\Finder;
use FlipbookKit\Reading\Paragraphs;
use FlipbookKit\Reading\WordMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Factory as Validator;

/** What readers do with the text of a publication. Pages whose text cannot be trusted have none here. */
final class TextController
{
    /** Pages of one article that are read as text. */
    private const PAGES = 50;

    public function __construct(private readonly Access $access, private readonly Validator $validator) {}

    /** The text of a page, for people who use a screen reader. */
    public function text(Request $request, int $version, int $number): JsonResponse
    {
        $page = $this->page($request, $this->access->version($request, $version), $number);

        return $this->answer(['text' => $page->quality === TextQuality::Good ? $page->text : '']);
    }

    /** The words of a page and their places, so that they can be chosen. */
    public function words(Request $request, int $version, int $number): JsonResponse
    {
        $page = $this->page($request, $this->access->version($request, $version), $number);

        return $this->answer(['lines' => $page->quality === TextQuality::Good ? (new WordMap($page))->places() : []]);
    }

    public function search(Request $request, Finder $finder, int $version): JsonResponse
    {
        $version = $this->access->version($request, $version);
        $query = $request->query('q');

        return $this->answer($finder->find($version, is_string($query) ? mb_substr(mb_scrub($query), 0, 200) : '', $this->access->pages($request, $version)));
    }

    /** The article to which a page belongs, or the page alone, as text without layout. */
    public function reading(Request $request, int $version, int $number): JsonResponse
    {
        $version = $this->access->version($request, $version);
        $this->page($request, $version, $number);
        $last = $this->access->pages($request, $version) ?? PHP_INT_MAX;
        $article = $version->publication->articles()->where('first_page', '<=', $number)->where('last_page', '>=', $number)
            ->where(static fn ($query) => $query->whereNull('version_id')->orWhere('version_id', $version->id))->get()->last();
        $from = $article->first_page ?? $number;
        $pages = $version->pages()->whereBetween('number', [$from, min($article->last_page ?? $number, $from + self::PAGES - 1, $last)])->get();

        return $this->answer([
            'title' => $article?->title, 'author' => $article?->author,
            'pages' => $pages->map(static fn (Page $page): array => [
                'page' => $page->number, 'parts' => $page->quality === TextQuality::Good ? Paragraphs::of($page) : null,
            ])->all(),
        ]);
    }

    /** For readers who share a quote: they send the numbers of its words, and get a link. */
    public function quote(Request $request, int $publication): JsonResponse
    {
        $publication = Publication::query()->find($publication);
        abort_unless($publication !== null && $this->access->mayReadNow($request, $publication), 404);
        $input = $this->validator->make($request->all(), [
            'version' => 'required|integer', 'page' => 'required|integer|min:1', 'first' => 'required|integer|min:0', 'last' => 'required|integer|min:0',
        ])->validate();
        // The words of an older PDF may be others.
        abort_if((int) $input['version'] !== $publication->current_version_id, 410);
        $version = $publication->currentVersion->setRelation('publication', $publication);
        abort_unless($this->access->maySeePage($request, $version, (int) $input['page']), 403);
        $quote = Quote::choose($version, (int) $input['page'], (int) $input['first'], (int) $input['last']) ?? abort(422);
        $quote->setRelation('publication', $publication);

        return new JsonResponse(['text' => $quote->text, 'url' => $quote->url(), 'short' => ShortLink::to($publication, quote: $quote)->url()]);
    }

    private function page(Request $request, Version $version, int $number): Page
    {
        abort_unless($this->access->maySeePage($request, $version, $number), 403);

        // The browser of the publisher may still be sending it.
        return $version->pages()->where('number', $number)->first() ?? abort(404);
    }

    /** @param array<string, mixed> $data */
    private function answer(array $data): JsonResponse
    {
        return (new JsonResponse($data))->header('Cache-Control', 'private, no-cache');
    }
}
