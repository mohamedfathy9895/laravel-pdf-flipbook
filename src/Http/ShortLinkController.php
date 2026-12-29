<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Publication;
use FlipbookKit\Models\ShortLink;
use FlipbookKit\Statistics\Counter;
use FlipbookKit\Statistics\Robots;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Factory as Validator;

/** Short addresses for sharing: see ShortLink. */
final class ShortLinkController
{
    public function __construct(private readonly Access $access, private readonly Validator $validator, private readonly Counter $counter) {}

    public function follow(Request $request, string $code): RedirectResponse
    {
        $link = ShortLink::query()->where('code', strtolower($code))->first();
        $version = $link?->publication?->currentVersion?->setRelation('publication', $link->publication);
        // The address it leads to holds the title, which not everybody may know.
        abort_unless($version !== null && ($this->access->mayRead($request, $version) || $this->access->needsPassword($request, $version)), 404);

        if (! Robots::is($request->userAgent()) && ! $this->access->mayPublish($request, $link->publication)) {
            $this->counter->add($link->publication_id, 'short', $link->target);
        }

        // Not kept by browsers, so that each use can be counted and the target can move.
        return new RedirectResponse($link->target(), 302, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex']);
    }

    /** For readers who share. There is one link for each place, so repeated requests add nothing. */
    public function create(Request $request, int $publication): JsonResponse
    {
        $publication = Publication::query()->find($publication);
        abort_unless($publication !== null && $this->access->mayReadNow($request, $publication), 404);
        $input = $this->validator->make($request->all(), [
            'article' => 'nullable|integer',
            'page' => 'nullable|integer|min:1|max:'.($publication->currentVersion->page_count ?? 1),
        ])->validate();
        $article = isset($input['article']) ? $publication->articles()->find((int) $input['article']) ?? abort(404) : null;

        return new JsonResponse(['url' => ShortLink::to($publication, $article, isset($input['page']) ? (int) $input['page'] : null)->url()]);
    }
}
