<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Articles\Relocator;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\PublicationState;
use FlipbookKit\Models\ShortLink;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use FlipbookKit\Processing\BrowserSupplied;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/** The pages for publishers: all publications, a new one, and the settings of one. */
final class DashboardController
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly Access $access,
        private readonly Assets $assets,
        private readonly BrowserSupplied $browser,
        private readonly Relocator $relocator,
        private readonly Factory $views,
        private readonly UrlGenerator $urls,
        private readonly Repository $config,
    ) {}

    public function index(Request $request): View
    {
        $this->signedIn($request);
        $mayAdd = $this->access->mayPublish($request, null);
        $found = $this->mine($request, $request->integer('before'));
        // Sites may let people change some publications, but add none.
        abort_unless($mayAdd || $found->isNotEmpty(), 403);
        $more = $found->count() > self::PER_PAGE;
        $shown = $found->take(self::PER_PAGE)->load('latestVersion');

        return $this->views->make('flipbook::dashboard', [
            'assets' => $this->assets,
            'mayAdd' => $mayAdd,
            'publications' => $shown->map(fn (Publication $publication): array => [
                'publication' => $publication,
                'state' => $publication->stateNow()->value,
                'work' => $this->work($publication),
            ]),
            'newest' => $request->integer('before') > 0,
            'older' => $more ? $shown->last()?->id : null,
        ]);
    }

    /** The form that uploads a PDF. With ?version= it shows how the processing goes. */
    public function create(Request $request): View
    {
        $this->signedIn($request);
        $version = $request->integer('version') > 0 ? Version::query()->find($request->integer('version')) : null;
        $replaced = $request->integer('publication') > 0 ? $this->access->published($request, $request->integer('publication')) : null;
        // Whoever may only change a publication can still finish the work on its PDF.
        abort_unless($replaced !== null || $this->access->mayPublish($request, null)
            || ($version?->publication !== null && $this->access->mayPublish($request, $version->publication)), 403);

        return $this->views->make('flipbook::publish', [
            'assets' => $this->assets,
            'megabytes' => (int) $this->config->get('flipbook.limits.max_megabytes'),
            'pages' => (int) $this->config->get('flipbook.limits.max_pages'),
            'replaced' => $replaced,
            'options' => ['url' => $this->base(), 'publication' => $replaced?->id, 'words' => __('flipbook::pages.progress')],
        ]);
    }

    public function edit(Request $request, int $publication): View
    {
        $publication = $this->access->published($request, $publication);

        return $this->views->make('flipbook::edit', [
            'assets' => $this->assets,
            'publication' => $publication,
            'online' => $publication->current_version_id !== null,
            'work' => $this->work($publication),
            'options' => [
                'url' => $this->base(),
                'publication' => PublicationController::describe($publication),
                'words' => __('flipbook::pages.settings'),
            ],
        ]);
    }

    public function articles(Request $request, int $publication): View
    {
        $publication = $this->access->published($request, $publication);
        $version = $publication->currentVersion ?? $publication->latestVersion;

        return $this->views->make('flipbook::articles', [
            'assets' => $this->assets,
            'publication' => $publication,
            'options' => [
                'url' => $this->base(),
                'publication' => $publication->id,
                // For drawing pictures of its pages.
                'version' => $version?->id,
                'pages' => $version?->page_count,
                'articles' => ArticleController::list($publication),
                'words' => __('flipbook::pages.article_editor') + ['errors' => __('flipbook::pages.settings.errors')],
            ],
        ]);
    }

    /** Videos on the pages of the PDF that is online or, before that, the latest. */
    public function videos(Request $request, int $publication): View
    {
        $publication = $this->access->published($request, $publication);
        $version = $publication->currentVersion ?? $publication->latestVersion;

        return $this->views->make('flipbook::videos', [
            'assets' => $this->assets, 'publication' => $publication, 'version' => $version,
            'megabytes' => (int) $this->config->get('flipbook.limits.max_video_megabytes'),
            'options' => [
                'url' => $this->base(), 'publication' => $publication->id, 'version' => $version?->id, 'pages' => $version?->page_count,
                'videos' => $version?->hotspots()->get()->map(HotspotController::describe(...))->all() ?? [],
                'words' => __('flipbook::pages.video_editor') + ['errors' => __('flipbook::pages.settings.errors')],
            ],
        ]);
    }

    /** What publishers pass on to authors and readers: links, QR codes, pictures and a text. */
    public function share(Request $request, Embedding $embedding, int $publication): View
    {
        $publication = $this->access->published($request, $publication);
        $articles = $publication->articles()->get()->each->setRelation('publication', $publication);
        $version = $publication->currentVersion;
        $cover = $version?->cover_path === null ? null
            : $this->urls->route('flipbook.files', ['version' => $version->id, 'file' => $version->share_path === null ? 'cover.jpg' : 'share.jpg']);
        $front = $version?->cover_path === null ? null : $this->urls->route('flipbook.cover', $publication->slug);
        // Without its version: websites keep the code for years.
        $script = "\n<script src=\"".e($this->urls->to(Assets::FOLDER.'/embed.js')).'" async></script>';
        $kit = static function (?Article $article) use ($publication, $cover, $front, $script): array {
            $short = ShortLink::to($publication, $article)->url();
            $about = $article ?? $publication;
            $link = static fn (string $inside): string => '<a href="'.e($about->url()).'" data-flipbook-publication data-flipbook-mode="popup">'.$inside.'</a>'.$script;

            return [
                'title' => $about->title, 'author' => $article?->author, 'url' => rawurldecode($about->url()), 'short' => $short,
                'text' => implode("\n", array_filter([$about->title, $article?->author, $article?->excerpt, $short])),
                'picture' => $article?->pictureUrl('share.jpg', closed: true) ?? $cover, 'file' => $about->slug,
                'embeds' => array_filter(['frame' => Embedding::frame($about->url(), $about->title), 'link' => $link(e($about->title)),
                    'cover' => $front === null ? null : $link('<img src="'.e($front).'" alt="'.e($about->title).'" width="240">')]),
            ];
        };

        return $this->views->make('flipbook::share', [
            'assets' => $this->assets, 'publication' => $publication, 'embeds' => $embedding->isAllowed(),
            'public' => $version !== null && $publication->stateNow() === PublicationState::Published,
            'kits' => [$kit(null), ...$articles->map($kit)->all()],
        ]);
    }

    /** Every PDF that the publication had, with the way back to it. */
    public function versions(Request $request, int $publication): View
    {
        $publication = $this->access->published($request, $publication);

        return $this->views->make('flipbook::versions', [
            'assets' => $this->assets,
            'publication' => $publication,
            'versions' => $publication->versions()->orderByDesc('number')->get(),
            'options' => ['url' => $this->base(), 'words' => __('flipbook::pages.pdf_words') + ['errors' => __('flipbook::pages.settings.errors')]],
        ]);
    }

    /**
     * What is still to be done, or null.
     *
     * @return array{text: string, action: string, url: string}|null
     */
    private function work(Publication $publication): ?array
    {
        $version = $publication->latestVersion;
        if ($version === null) {
            return null;
        }
        [$text, $action] = match ($version->status) {
            VersionStatus::Failed => [$version->errorMessage() ?? __('flipbook::pages.work.failed'), 'solve'],
            VersionStatus::Pending, VersionStatus::Processing => [__('flipbook::pages.work.processing', ['percent' => $version->progress]), 'follow'],
            VersionStatus::Ready => $this->browser->wanted($version) === [] ? [null, null] : [__('flipbook::pages.work.wanted'), 'finish'],
        };

        if ($text === null && $this->relocator->open($publication)->isNotEmpty()) {
            return [
                'text' => (string) __('flipbook::pages.work.moved'), 'action' => (string) __('flipbook::pages.work.check'),
                'url' => $this->urls->route('flipbook.publications.articles', $publication->id),
            ];
        }

        return $text === null ? null : [
            'text' => (string) $text, 'action' => (string) __("flipbook::pages.work.$action"),
            'url' => $this->urls->route('flipbook.publish', ['version' => $version->id]),
        ];
    }

    /**
     * The newest first, and one more than a page holds when there are others.
     * The gate is asked about each, because it may decide differently for each.
     *
     * @return Collection<int, Publication>
     */
    private function mine(Request $request, int $before): Collection
    {
        $found = new Collection;
        $all = Publication::query()->when($before > 0, static fn ($query) => $query->where('id', '<', $before));
        foreach ($all->lazyByIdDesc(100) as $publication) {
            if ($this->access->mayPublish($request, $publication)) {
                $found->push($publication);
                if ($found->count() > self::PER_PAGE) {
                    break;
                }
            }
        }

        return $found;
    }

    /** Laravel then leads to the page for signing in. */
    private function signedIn(Request $request): void
    {
        if ($request->user() === null) {
            throw new AuthenticationException;
        }
    }

    /** The address under which the scripts find all others. */
    private function base(): string
    {
        return $this->urls->route('flipbook.dashboard');
    }
}
