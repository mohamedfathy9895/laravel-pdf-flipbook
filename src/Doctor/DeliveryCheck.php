<?php

declare(strict_types=1);

namespace FlipbookKit\Doctor;

use FlipbookKit\Storage\Delivery;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Asks for part of a small file as a browser would. Without ranges a reader has
 * to wait for the whole PDF, and without CORS a browser may not read it from
 * another host at all.
 */
final class DeliveryCheck
{
    private const CONTENT = 'flipbook-range-check';

    private const RANGE = ['Range' => 'bytes=9-13'];

    public function __construct(
        private readonly Repository $config,
        private readonly Factory $disks,
        private readonly Delivery $delivery,
        private readonly UrlGenerator $urls,
        private readonly Http $http,
    ) {}

    /** @return iterable<Finding> */
    public function examine(): iterable
    {
        $name = trim((string) $this->config->get('flipbook.storage.disk'));
        $disk = $this->disks->disk($name);
        $path = ltrim(trim((string) $this->config->get('flipbook.storage.folder'), '/').'/doctor-'.bin2hex(random_bytes(6)).'.txt', '/');
        $disk->put($path, self::CONTENT);
        try {
            yield $this->site($path);
            $link = $this->delivery->link($name, $path, 'text/plain');
            if ($link !== null) {
                yield $this->storage($link);
            }
        } finally {
            $disk->delete($path);
        }
    }

    private function site(string $path): Finding
    {
        $site = rtrim((string) $this->config->get('app.url'), '/');
        try {
            $url = $site.$this->urls->temporarySignedRoute('flipbook.check', now()->addMinutes(5), ['path' => $path], false);
            $response = $this->client()->withHeaders(self::RANGE)->get($url);
        } catch (Throwable $e) {
            return new Finding('Web server', Level::Warning, "Not checked, because $site cannot be reached from here: {$e->getMessage()}",
                'Set APP_URL in .env to the address of the site.');
        }
        $limit = $response->header('X-Flipbook-Upload-Limit');
        if ($limit === '') {
            return new Finding('Web server', Level::Warning, "Not checked, because $site gave another answer (status {$response->status()}).",
                'Set APP_URL in .env to the address of the site, and see that it is not in maintenance mode or behind a password.');
        }
        if ((int) $limit < 1024 * 1024) {
            return new Finding('Web server', Level::Error, 'Its PHP accepts only '.$this->megabytes((int) $limit).' at a time.',
                'Set file_uploads = On, and upload_max_filesize and post_max_size to 2M or more, in the php.ini of the web server.');
        }

        return $this->ranged($response)
            ? new Finding('Web server', Level::Ok, 'Sends parts of files, and its PHP accepts '.$this->megabytes((int) $limit).' at a time.')
            : new Finding('Web server', Level::Warning, 'Does not send parts of files (range requests), so readers wait for the whole PDF.',
                'Let the web server or proxy pass on the Range header, and do not compress PDFs there.');
    }

    private function storage(string $link): Finding
    {
        $origin = $this->origin();
        $fix = 'Allow this site in the CORS rules of the bucket: see docs/storage.md.';
        try {
            $response = $this->client()->withHeaders(self::RANGE + ['Origin' => $origin])->get($link);
            // Some browsers ask first whether they may send a Range header.
            $question = $this->client()->withHeaders([
                'Origin' => $origin, 'Access-Control-Request-Method' => 'GET', 'Access-Control-Request-Headers' => 'range',
            ])->send('OPTIONS', $link);
        } catch (Throwable $e) {
            return new Finding('Storage links', Level::Error, 'The storage cannot be reached: '.$e->getMessage(), 'Check "endpoint" and "url" of the disk in config/filesystems.php.');
        }
        if (! $response->successful()) {
            return new Finding('Storage links', Level::Error, "The storage refuses its own links (status {$response->status()}).",
                'Check the key, region and endpoint of the disk, and the clock of this server.');
        }
        if (! $this->ranged($response)) {
            return new Finding('Storage links', Level::Error, 'The storage does not send parts of files (range requests).', 'Use a storage that supports the Range header.');
        }
        $allowed = static fn (Response $r): bool => in_array($r->header('Access-Control-Allow-Origin'), ['*', $origin], true);
        if (! $allowed($response) || ! $question->successful() || ! $allowed($question)) {
            return new Finding('Storage links', Level::Error, "Browsers may not read files from the storage on $origin (CORS).", $fix);
        }
        $visible = strtolower($response->header('Access-Control-Expose-Headers'));
        foreach (['accept-ranges', 'content-length', 'content-range'] as $header) {
            if ($visible !== '*' && ! str_contains($visible, $header)) {
                return new Finding('Storage links', Level::Warning, "The storage hides the header \"$header\" from browsers (CORS), so readers may wait for the whole PDF.", $fix);
            }
        }

        return new Finding('Storage links', Level::Ok, "Browsers on $origin can read parts of files.");
    }

    private function ranged(Response $response): bool
    {
        return $response->status() === 206 && $response->body() === substr(self::CONTENT, 9, 5)
            && $response->header('Content-Range') === 'bytes 9-13/'.strlen(self::CONTENT);
    }

    /** What a browser sends for pages of this site. */
    private function origin(): string
    {
        $url = parse_url((string) $this->config->get('app.url')) ?: [];

        return ($url['scheme'] ?? 'http').'://'.($url['host'] ?? 'localhost').(isset($url['port']) ? ":{$url['port']}" : '');
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http->timeout(10)->connectTimeout(5);
    }

    private function megabytes(int $bytes): string
    {
        return round($bytes / 1024 / 1024, 1).' MB';
    }
}
