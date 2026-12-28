<?php

declare(strict_types=1);

namespace FlipbookKit\View;

use FlipbookKit\Http\Access;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\View\Component;

/**
 * <x-flipbook-highlights> lists articles with links to them: those of one
 * publication, or the newest of all that everybody may read.
 */
final class Highlights extends Component
{
    /** @var Collection<int, Article> */
    public Collection $articles;

    /**
     * @param  Publication|string|null  $publication  itself, or its name in the address
     * @param  string|null  $section  only articles of this section
     */
    public function __construct(
        Access $access, Request $request,
        Publication|string|null $publication = null,
        ?string $section = null,
        int $limit = 12,
        public ?string $heading = null,
    ) {
        if (is_string($publication)) {
            $publication = Publication::query()->where('slug', $publication)->first() ?? false;
        }
        // People see here only what they could open.
        if ($publication === false || ($publication !== null && ! $access->mayReadNow($request, $publication))) {
            $this->articles = new Collection;

            return;
        }
        $query = $publication !== null ? $publication->articles() : Article::query()->select('flipbook_articles.*')
            ->join('flipbook_publications', 'flipbook_publications.id', '=', 'flipbook_articles.publication_id')
            ->whereIn('publication_id', Publication::query()->public()->select('id'))
            ->orderByDesc('flipbook_publications.published_at')->orderByDesc('publication_id')->orderBy('first_page')->orderBy('flipbook_articles.id');
        $this->articles = $query->with('publication')->when($section !== null, static fn ($query) => $query->where('section', $section))
            ->limit($limit)->get();
    }

    public function shouldRender(): bool
    {
        return $this->articles->isNotEmpty();
    }

    public function render(): View
    {
        return view('flipbook::components.highlights');
    }
}
