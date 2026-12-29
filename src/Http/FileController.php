<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Version;
use FlipbookKit\Storage\Delivery;
use FlipbookKit\Uploads\PartSize;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The files of a version, for readers. */
final class FileController
{
    private const TYPES = ['document.pdf' => 'application/pdf', 'preview.pdf' => 'application/pdf', 'original.pdf' => 'application/pdf', 'cover.jpg' => 'image/jpeg', 'share.jpg' => 'image/jpeg'];

    public function __construct(
        private readonly Access $access,
        private readonly Delivery $delivery,
        private readonly Passes $passes,
        private readonly UrlGenerator $urls,
    ) {}

    /**
     * Where the viewer loads the PDF from. It asks again when the link has run
     * out. With ?original=1, publishers get the PDF as it was uploaded.
     */
    public function source(Request $request, int $version): JsonResponse
    {
        $version = $this->access->version($request, $version);
        $original = $request->boolean('original');
        abort_if($original && ! $this->access->mayPublish($request, $version->publication), 404);
        $last = $this->access->pages($request, $version);
        if ($last === 0) {
            return (new JsonResponse(['error' => 'form'], 403))->header('Cache-Control', 'no-store');
        }
        $file = $original ? 'original.pdf' : ($last === null ? 'document.pdf' : 'preview.pdf');
        $path = $this->path($version, $file);
        $sizes = $version->pageSizes();
        $link = $this->delivery->link($version->disk, $path, 'application/pdf');

        return (new JsonResponse([
            'url' => $link ?? $this->urls->route('flipbook.files', ['version' => $version->id, 'file' => $file] + $this->passes->forAddresses($request)),
            'bytes' => $last !== null ? $version->preview_bytes : ($original || $version->web_path === null ? $version->original_bytes : $version->web_bytes),
            // In seconds from now, because the clock of the reader may be wrong.
            'expires_in' => $link === null ? null : $this->delivery->linkSeconds(),
            'pages' => $sizes === null || $last === null ? $sizes : array_slice($sizes, 0, $last),
        ]))->header('Cache-Control', 'no-store');
    }

    public function file(Request $request, int $version, string $file): Response
    {
        $version = $this->access->version($request, $version);
        abort_if($file === 'original.pdf' && ! $this->access->mayPublish($request, $version->publication), 404);
        $path = $this->path($version, $file);
        abort_if($path === null, 404);
        // Before the form is sent, there is only the PDF with the free pages.
        abort_if(in_array($file, ['document.pdf', 'original.pdf'], true) && $this->access->pages($request, $version) !== null, 403);
        // The name under which it is saved, instead of being shown.
        $name = $request->boolean('download') ? $version->publication->title.'.'.pathinfo($file, PATHINFO_EXTENSION) : null;

        return $this->delivery->respond($request, $version->disk, $path, self::TYPES[$file], $name);
    }

    /**
     * For flipbook:doctor, which signs the address: shows whether the web
     * server passes ranges on, and how large a request its PHP accepts.
     */
    public function check(Request $request): Response
    {
        abort_unless($request->hasValidRelativeSignature(), 403);
        $response = $this->delivery->send($request, (string) config('flipbook.storage.disk'), (string) $request->query('path'), 'text/plain');
        $response->headers->set('X-Flipbook-Upload-Limit', (string) (ini_get('file_uploads') ? PartSize::phpLimit() : 0));

        return $response;
    }

    private function path(Version $version, string $file): ?string
    {
        return match ($file) {
            'document.pdf' => $version->web_path ?? $version->original_path,
            'original.pdf' => $version->original_path,
            'preview.pdf' => $version->preview_path,
            'cover.jpg' => $version->cover_path,
            'share.jpg' => $version->share_path,
            default => null,
        };
    }
}
