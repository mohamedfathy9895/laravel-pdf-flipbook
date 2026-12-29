<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Extraction\TextQuality;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Hotspot;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Quote;
use FlipbookKit\Models\Version;
use FlipbookKit\Statistics\Counter;
use FlipbookKit\Statistics\Robots;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The pages for readers: the publication, and the question for its password. */
final class PageController
{
    public function __construct(
        private readonly Access $access,
        private readonly Passwords $passwords,
        private readonly Assets $assets,
        private readonly Factory $views,
        private readonly UrlGenerator $urls,
        private readonly Repository $config,
        private readonly Counter $counter,
        private readonly Passes $passes,
        private readonly Embedding $embedding,
    ) {}

    public function read(Request $request, string $publication, ?string $article = null): Response|RedirectResponse
    {
        [$given, $version] = [$publication, $this->online($publication)];
        $publication = $version->publication;
        $embedded = $this->embedding->isAsked($request);
        if ($embedded) {
            $this->embedding->speak($request);
        }
        if ($this->access->needsPassword($request, $version)) {
            // Browsers keep no session for a page inside another site.
            return $this->askPassword($publication, link: $embedded ? $request->url() : null);
        }
        abort_unless($this->access->mayRead($request, $version), 404);
        $name = $article;
        $article = $name === null ? null : Article::findByAddress($name, $publication->id)?->setRelation('publication', $publication) ?? abort(404);
        if ($given !== $publication->slug || $name !== $article?->slug) {
            return $this->moved($request, $article?->url() ?? $publication->url());
        }
        $counted = $this->config->get('flipbook.statistics.enabled') && ! $this->access->mayPublish($request, $publication);
        // Most of them never run the script that reports visits.
        if ($counted && Robots::is($request->userAgent())) {
            $this->counter->add($publication->id, 'filtered');
        }
        // The last page that can be seen before the form is sent: none, some, or null for all.
        $last = $this->access->pages($request, $version);
        $pass = $this->passes->forAddresses($request);
        $form = $publication->leadForm;
        $asks = $form?->active && $this->passes->lead($request, $publication) === null && ! $this->access->mayPublish($request, $publication);
        $address = fn (string $name, array $more = []): string => $this->urls->route("flipbook.$name", ['version' => $version->id] + $more + $pass);
        $code = $request->query('quote');
        $quote = is_string($code) ? Quote::query()->where('publication_id', $publication->id)->where('code', $code)->first() : null;
        $place = $quote?->placeIn($version);
        $wanted = $place['page'] ?? $article->first_page ?? 1;
        [$quoted, $place] = [$place !== null, $last !== null && $wanted > $last ? null : $place];
        $readable = $version->pages()->where('quality', TextQuality::Good->value)->exists();
        $text = $version->text_source === null ? null : fn (string $name): string => str_replace('/0/', '/{page}/', $address($name, ['number' => 0]));
        $articles = $publication->articles()->get()->each->setRelation('publication', $publication);
        $videos = $version->hotspots()->get()->filter(static fn (Hotspot $hotspot): bool => $last === null || $hotspot->page <= $last)->map(static fn (Hotspot $hotspot): ?array => $hotspot->forViewer($pass))->filter()->values()->all();
        $reader = (array) $this->config->get('flipbook.reader');
        $change = fn (array $options): array => $embedded ? $this->embedding->change($request, $options, $article?->url() ?? $publication->url()) : $options;

        return $this->answer($publication, $this->views->make('flipbook::read', [
            'publication' => $publication,
            'title' => $article === null ? $publication->title : "{$article->title} - {$publication->title}",
            'heading' => $article->title ?? $publication->title,
            // Only what everybody may read is shown to other sites.
            'preview' => $publication->isPublic() ? Preview::of($version, $article, $place === null ? null : $quote, $this->embedding->isAllowed()) : null,
            'assets' => $this->assets,
            // For read() of the viewer: see docs/viewer.md.
            'options' => $change([
                // Null when the form comes before everything.
                'source' => $last === 0 ? null : $address('source'),
                // Null when the server has no text: the browser then reads it from the PDF.
                'text' => $text === null ? null : $text('text'),
                // False when no page has text that can be trusted.
                'search' => $text === null ? null : ($readable ? $address('search') : false),
                'words' => $text === null ? null : ($readable ? $text('words') : false),
                'reading' => $text !== null && $readable ? $text('reading') : false,
                'quotes' => $text !== null && $readable && ($reader['share'] ?? true)
                    ? ['url' => $this->urls->route('flipbook.publications.show', $publication->id), 'version' => $version->id] : false,
                'marks' => $place === null ? [] : array_map(static fn (array $mark): array => [$place['page'], ...$mark], $place['marks']),
                'notice' => is_string($code) && ! $quoted ? __('flipbook::pages.quote_gone') : null,
                'statistics' => $counted ? ['url' => $address('visits'), 'article' => $article?->id] : null,
                'resume' => "flipbook:{$publication->id}",
                'title' => $publication->title,
                'page' => $wanted,
                'direction' => $publication->direction,
                'language' => str_replace('_', '-', app()->getLocale()),
                'theme' => $reader['theme'] ?? 'auto',
                'brand' => [
                    'name' => (string) (($reader['name'] ?? null) ?: $this->config->get('app.name')),
                    'href' => $this->urls->to('/'),
                ] + (($reader['logo'] ?? null) ? ['logo' => $this->urls->to($reader['logo'])] : []),
                'print' => (bool) ($reader['print'] ?? true),
                'download' => $last === null && ($reader['download'] ?? true)
                    ? $address('files', ['file' => 'document.pdf', 'download' => 1]) : false,
                'share' => ($reader['share'] ?? true) ? [
                    'url' => $article?->url() ?? $publication->url(),
                    'text' => $article === null ? $publication->title : "{$article->title} - {$publication->title}",
                    'short' => ['url' => $this->urls->route('flipbook.publications.show', $publication->id), 'article' => $article?->id],
                ] + (is_array($reader['networks'] ?? null) ? ['networks' => array_values($reader['networks'])] : []) : false,
            ] + ($asks ? ['form' => LeadController::describe($form, (int) $version->page_count) + [
                'url' => $this->urls->route('flipbook.leads.create', ['publication' => $publication->id] + ($embedded ? ['lang' => app()->getLocale()] : [])), 'article' => $article?->id, 'closed' => $last !== null, 'id' => $form->id,
                'cover' => $version->cover_path === null ? null : $address('files', ['file' => 'cover.jpg']),
            ]] : []) + ($videos === [] ? [] : ['videos' => $videos]) + ($articles->isEmpty() ? [] : ['contents' => $this->contents($articles)])),
        ]));
    }

    /**
     * The table of contents of the viewer. Articles of one section that follow
     * each other stand below its name.
     *
     * @param  iterable<Article>  $articles
     * @return list<array<string, mixed>>
     */
    private function contents(iterable $articles): array
    {
        $list = [];
        foreach ($articles as $article) {
            $entry = ['title' => $article->title, 'page' => $article->first_page];
            $last = array_key_last($list);
            if ($article->section === null) {
                $list[] = $entry;
            } elseif ($last !== null && isset($list[$last]['items']) && $list[$last]['title'] === $article->section) {
                $list[$last]['items'][] = $entry;
            } else {
                $list[] = ['title' => $article->section, 'page' => $article->first_page, 'items' => [$entry]];
            }
        }

        return $list;
    }

    /** To the address of today, with the page number that may be in the old one. */
    private function moved(Request $request, string $url): RedirectResponse
    {
        $query = $request->getQueryString();

        // Not kept by browsers, because the old name may come back one day.
        return new RedirectResponse($url.($query === null ? '' : "?$query"), 301, ['Cache-Control' => 'no-cache']);
    }

    /** The answer to the form that asks for the password. */
    public function unlock(Request $request, string $publication): Response|RedirectResponse
    {
        $version = $this->online($publication);
        if ($this->access->needsPassword($request, $version)) {
            $password = $request->input('password');
            $result = $this->passwords->try($request, $version->publication, is_string($password) ? $password : '');
            if ($result !== true) {
                return $this->askPassword($version->publication, $result);
            }
        }
        abort_unless($this->access->mayRead($request, $version), 404);

        // The same address, with the page number that may be in it.
        return new RedirectResponse($request->fullUrl(), 303);
    }

    /** The cover of today, for websites that show it for years. */
    public function cover(Request $request, string $publication): RedirectResponse
    {
        $version = $this->online($publication);
        abort_unless($this->access->mayRead($request, $version) && $version->cover_path !== null, 404);

        return new RedirectResponse($this->urls->route('flipbook.files', ['version' => $version->id, 'file' => 'cover.jpg']), 302, ['Cache-Control' => 'no-cache']);
    }

    private function online(string $slug): Version
    {
        $publication = Publication::findByAddress($slug);

        return $publication?->currentVersion?->setRelation('publication', $publication) ?? abort(404);
    }

    /**
     * @param  false|int|null  $result  null at first, false after a wrong password, or the seconds to wait
     * @param  string|null  $link  where to ask instead, in a window of its own
     */
    private function askPassword(Publication $publication, false|int|null $result = null, ?string $link = null): Response
    {
        $page = $this->answer($publication, $this->views->make('flipbook::password', [
            'publication' => $publication, 'assets' => $this->assets, 'link' => $link, 'error' => match (true) {
                $result === null => null,
                $result === false => __('flipbook::pages.password.wrong'),
                default => __('flipbook::pages.password.wait', ['seconds' => $result]),
            },
        ]));

        return is_int($result) ? $page->setStatusCode(429)->header('Retry-After', (string) $result)
            : $page->setStatusCode($result === null ? 200 : 422);
    }

    /** What is not for everybody stays out of search engines, and out of the browser's own store. */
    private function answer(Publication $publication, View $view): Response
    {
        // Beside the policy that the site may have of its own.
        $response = new Response($view);
        $response->headers->set('Content-Security-Policy', $this->embedding->policy(), false);

        if (! $publication->isPublic()) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        // With a form, each reader gets another page.
        return $publication->isPublic() && ! $publication->leadForm?->active ? $response : $response->header('Cache-Control', 'no-store, private');
    }
}
