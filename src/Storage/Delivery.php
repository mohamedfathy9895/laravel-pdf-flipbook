<?php

declare(strict_types=1);

namespace FlipbookKit\Storage;

use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sends stored files to browsers, whole or in ranges. Who may have them is decided by the caller. */
final class Delivery
{
    public function __construct(private readonly Factory $disks) {}

    /**
     * A link straight to the storage, for a limited time. Null when the disk
     * has none; send() works for every disk.
     *
     * @param  string|null  $name  saves the file under this name, instead of showing it
     */
    public function link(string $disk, string $path, string $type, ?string $name = null): ?string
    {
        $files = $this->disks->disk($disk);
        if ($files instanceof LocalFilesystemAdapter || ! $files instanceof FilesystemAdapter || ! $files->providesTemporaryUrls()) {
            return null;
        }

        return $files->temporaryUrl($path, now()->addSeconds($this->linkSeconds()), [
            'ResponseContentType' => $type,
            'ResponseContentDisposition' => $this->disposition($name),
            'ResponseCacheControl' => 'private, max-age='.$this->linkSeconds(),
        ]);
    }

    /** The file itself, or the way to it where the disk has links. */
    public function respond(Request $request, string $disk, string $path, string $type, ?string $name = null): Response
    {
        $link = $this->link($disk, $path, $type, $name);

        return $link === null ? $this->send($request, $disk, $path, $type, $name)
            : new RedirectResponse($link, 302, ['Cache-Control' => 'private, no-store']);
    }

    public function linkSeconds(): int
    {
        return max(1, (int) round(60 * (float) config('flipbook.storage.link_minutes')));
    }

    public function send(Request $request, string $disk, string $path, string $type, ?string $name = null): Response
    {
        $files = $this->disks->disk($disk);
        abort_unless($files->exists($path), 404);
        // Changes whenever the file does, so that ranges of two files are never mixed.
        $etag = sha1($path.'|'.$files->size($path).'|'.$files->lastModified($path));
        $headers = [
            'Content-Type' => $type, 'Content-Disposition' => $this->disposition($name), 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-cache', 'Accept-Ranges' => 'bytes',
        ];
        $response = $files instanceof LocalFilesystemAdapter
            ? new BinaryFileResponse($files->path($path), 200, $headers, false)
            : $this->stream($request, $files, $path, $headers, "\"$etag\"");
        $response->setEtag($etag);
        $response->isNotModified($request);

        return $response;
    }

    private function disposition(?string $name): string
    {
        if ($name === null) {
            return 'inline';
        }
        $name = trim((string) preg_replace('~[\\x00-\\x1F\\x7F/\\\\]+~', '-', $name));
        // For programs that know only plain letters.
        $plain = (string) preg_replace('~[^\\x20-\\x7E]+|%~', '_', $name);

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $plain);
    }

    /**
     * For disks with neither local files nor links, such as FTP. The start of
     * the file is read and thrown away to reach a range, so this is slow.
     *
     * @param  array<string, string>  $headers
     */
    private function stream(Request $request, Filesystem $files, string $path, array $headers, string $etag): StreamedResponse
    {
        $size = $files->size($path);
        [$from, $to, $status] = [0, $size - 1, 200];
        $condition = $request->headers->get('If-Range');
        if (($condition === null || $condition === $etag)
            && preg_match('/^bytes=(\d*)-(\d*)$/', (string) $request->headers->get('Range'), $m) && $m[1].$m[2] !== '') {
            [$from, $to] = $m[1] === '' ? [max(0, $size - (int) $m[2]), $size - 1] : [(int) $m[1], $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1)];
            if ($from >= $size || $from > $to) {
                return new StreamedResponse(static function (): void {}, 416, ['Content-Range' => "bytes */$size"]);
            }
            $status = 206;
            $headers['Content-Range'] = "bytes $from-$to/$size";
        }
        $headers['Content-Length'] = (string) ($to - $from + 1);

        return new StreamedResponse(static function () use ($files, $path, $from, $to): void {
            $stream = $files->readStream($path);
            if (! is_resource($stream)) {
                return;
            }
            for ($skip = $from; $skip > 0 && ! feof($stream); $skip -= strlen($data)) {
                $data = (string) fread($stream, min($skip, 65536));
            }
            for ($left = $to - $from + 1; $left > 0 && ! feof($stream); $left -= strlen($data)) {
                echo $data = (string) fread($stream, min($left, 65536));
                flush();
            }
            fclose($stream);
        }, $status, $headers);
    }
}
