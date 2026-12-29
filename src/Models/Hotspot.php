<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A video on a page of one PDF. A PDF that replaces another gets copies of its
 * videos: see Publication::putOnline().
 *
 * @property int $id
 * @property int $version_id
 * @property int $page
 * @property float $x share of the page from its left edge to the video, 0 to 1
 * @property float $y from its top edge
 * @property float $width
 * @property float $height
 * @property string $title
 * @property string $provider "youtube", "vimeo" or "file"
 * @property string|null $video the code there, or the path of the file; null until it is uploaded
 * @property string|null $disk of the file
 * @property Version $version
 */
final class Hotspot extends Model
{
    protected $table = 'flipbook_hotspots';

    protected $fillable = ['page', 'x', 'y', 'width', 'height', 'title', 'provider', 'video'];

    protected $casts = ['version_id' => 'integer', 'page' => 'integer', 'x' => 'float', 'y' => 'float', 'width' => 'float', 'height' => 'float'];

    protected static function booted(): void
    {
        self::updated(static function (self $hotspot): void {
            if ($hotspot->getOriginal('provider') === 'file' && $hotspot->wasChanged('video')) {
                self::removeFile($hotspot->getOriginal('disk'), $hotspot->getOriginal('video'));
            }
        });
        self::deleted(static fn (self $hotspot) => self::removeFile($hotspot->disk, $hotspot->video));
    }

    /** @return BelongsTo<Version, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(Version::class);
    }

    /**
     * What an address of YouTube or Vimeo leads to, or null when it is neither.
     *
     * @return array{provider: string, video: string}|null
     */
    public static function fromAddress(string $address): ?array
    {
        $address = trim($address);
        $parts = parse_url(preg_match('~^https?://~i', $address) ? $address : "https://$address");
        $host = preg_replace('/^(www|m)\./', '', strtolower($parts['host'] ?? ''));
        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);
        $code = static fn (string $pattern, mixed $from): ?string => is_string($from) && preg_match("~^$pattern$~D", $from, $m) ? $m[1] : null;
        $youtube = match ($host) {
            'youtu.be' => $code('([\w-]{11})', $path),
            'youtube.com', 'youtube-nocookie.com', 'music.youtube.com' => $path === 'watch' ? $code('([\w-]{11})', $query['v'] ?? null)
                : $code('(?:embed|shorts|live|v)/([\w-]{11})', $path),
            default => null,
        };
        if ($youtube !== null) {
            return ['provider' => 'youtube', 'video' => $youtube];
        }
        if (! in_array($host, ['vimeo.com', 'player.vimeo.com'], true)
            || ! preg_match('~^(?:video/|channels/[\w-]+/|groups/[\w-]+/videos/)?(\d{1,15})(?:/(\w{1,40}))?$~D', $path, $m)) {
            return null;
        }
        // Videos that are not listed have a second code.
        $second = $m[2] ?? $code('(\w{1,40})', $query['h'] ?? null);

        return ['provider' => 'vimeo', 'video' => $m[1].($second === null ? '' : "/$second")];
    }

    /** The address that a publisher would know it by. Null for files. */
    public function address(): ?string
    {
        return match ($this->provider) {
            'youtube' => "https://youtu.be/$this->video",
            'vimeo' => "https://vimeo.com/$this->video",
            default => null,
        };
    }

    /**
     * For the viewer: see docs/viewer.md.
     *
     * @param  array<string, string>  $more  for the address of its file
     * @return array<string, mixed>|null null while there is nothing to play
     */
    public function forViewer(array $more = []): ?array
    {
        return $this->video === null ? null : $this->only(['page', 'x', 'y', 'width', 'height', 'title'])
            + ($this->provider === 'file' ? ['src' => route('flipbook.videos.file', ['video' => $this->id] + $more)] : [$this->provider => $this->video]);
    }

    /** Unless a copy for another PDF still plays it. */
    private static function removeFile(?string $disk, ?string $path): void
    {
        if ($disk !== null && $path !== null && ! self::query()->where('disk', $disk)->where('video', $path)->exists()) {
            rescue(static fn () => app(Factory::class)->disk($disk)->delete($path));
        }
    }
}
