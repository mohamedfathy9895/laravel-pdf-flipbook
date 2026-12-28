<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Publication;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The pages that people see: one to read on, and one to publish. */
final class PageController
{
    public function __construct(
        private readonly Access $access,
        private readonly Assets $assets,
        private readonly Factory $views,
        private readonly UrlGenerator $urls,
        private readonly Repository $config,
    ) {}

    public function read(Request $request, string $publication): View
    {
        $publication = Publication::query()->where('slug', $publication)->first();
        $version = $publication?->currentVersion;
        abort_unless($version !== null && $this->access->mayRead($request, $version), 404);
        $reader = (array) $this->config->get('flipbook.reader');
        $address = fn (string $name, array $more): string => $this->urls->route("flipbook.$name", ['version' => $version->id] + $more);

        return $this->views->make('flipbook::read', [
            'publication' => $publication,
            'assets' => $this->assets,
            // For read() of the viewer: see docs/viewer.md.
            'options' => [
                'source' => $address('source', []),
                // Null when the server has no text: the browser then reads it from the PDF.
                'text' => $version->text_source === null ? null : str_replace('/0/', '/{page}/', $address('text', ['number' => 0])),
                'title' => $publication->title,
                'direction' => $publication->direction,
                'language' => str_replace('_', '-', app()->getLocale()),
                'theme' => $reader['theme'] ?? 'auto',
                'brand' => [
                    'name' => (string) (($reader['name'] ?? null) ?: $this->config->get('app.name')),
                    'href' => $this->urls->to('/'),
                ] + (($reader['logo'] ?? null) ? ['logo' => $this->urls->to($reader['logo'])] : []),
                'print' => (bool) ($reader['print'] ?? true),
                'download' => ($reader['download'] ?? true)
                    ? $address('files', ['file' => 'document.pdf', 'download' => 1]) : false,
            ],
        ]);
    }

    public function publish(Request $request): View
    {
        if ($request->user() === null) {
            // Laravel then leads to the page for signing in.
            throw new AuthenticationException;
        }
        abort_unless($this->access->mayPublish($request, null), 403);

        return $this->views->make('flipbook::publish', [
            'assets' => $this->assets,
            'megabytes' => (int) $this->config->get('flipbook.limits.max_megabytes'),
            'pages' => (int) $this->config->get('flipbook.limits.max_pages'),
            'options' => [
                // The page itself is the address under which all others are.
                'url' => $this->urls->route('flipbook.publish'),
                'words' => __('flipbook::pages.progress'),
            ],
        ]);
    }
}
