<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Version;
use FlipbookKit\Storage\Delivery;
use FlipbookKit\Uploads\PartSize;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** The files of a version, for readers. */
final class FileController
{
    private const TYPES = ['document.pdf' => 'application/pdf', 'cover.jpg' => 'image/jpeg', 'share.jpg' => 'image/jpeg'];

    public function __construct(
        private readonly Access $access,
        private readonly Delivery $delivery,
        private readonly UrlGenerator $urls,
    ) {}

    /** Where the viewer loads the PDF from. It asks again when the link has run out. */
    public function source(Request $request, int $version): JsonResponse
    {
        $version = $this->version($request, $version);
        $path = $version->web_path ?? $version->original_path;
        $link = $this->delivery->link($version->disk, $path, 'application/pdf');

        return (new JsonResponse([
            'url' => $link ?? $this->urls->route('flipbook.files', ['version' => $version->id, 'file' => 'document.pdf']),
            'bytes' => $version->web_path === null ? $version->original_bytes : $version->web_bytes,
            // In seconds from now, because the clock of the reader may be wrong.
            'expires_in' => $link === null ? null : $this->delivery->linkSeconds(),
            'pages' => $version->pageSizes(),
        ]))->header('Cache-Control', 'no-store');
    }

    public function file(Request $request, int $version, string $file): Response
    {
        $version = $this->version($request, $version);
        $path = match ($file) {
            'document.pdf' => $version->web_path ?? $version->original_path,
            'cover.jpg' => $version->cover_path,
            'share.jpg' => $version->share_path,
            default => null,
        };
        abort_if($path === null, 404);
        $link = $this->delivery->link($version->disk, $path, self::TYPES[$file]);
        if ($link !== null) {
            return new RedirectResponse($link, 302, ['Cache-Control' => 'private, no-store']);
        }

        return $this->delivery->send($request, $version->disk, $path, self::TYPES[$file]);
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

    private function version(Request $request, int $id): Version
    {
        $version = Version::query()->find($id);
        abort_unless($version !== null && $this->access->mayRead($request, $version), 404);

        return $version;
    }
}
