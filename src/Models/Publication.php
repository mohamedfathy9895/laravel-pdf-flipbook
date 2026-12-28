<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Something readers can open. Its PDF may be replaced: each upload is a Version.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string $direction "ltr" or "rtl"
 * @property int|null $current_version_id
 * @property Version|null $currentVersion
 */
final class Publication extends Model
{
    protected $table = 'flipbook_publications';

    protected $fillable = ['title', 'slug', 'direction'];

    protected $attributes = ['direction' => 'ltr'];

    protected static function booted(): void
    {
        self::creating(function (self $publication): void {
            $publication->slug = self::freeSlug($publication->slug ?? $publication->title);
        });
        // One by one, because the database would leave their files behind.
        self::deleting(function (self $publication): void {
            $publication->versions()->get()->each->delete();
        });
    }

    /** @return HasMany<Version, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(Version::class);
    }

    /** @return BelongsTo<Version, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(Version::class);
    }

    /** Keeps Arabic and other letters, which browsers show as they are. */
    private static function freeSlug(string $from): string
    {
        $base = Str::limit(Str::slug($from, language: null), 200, '');
        $base = $base !== '' ? $base : 'publication';
        for ($slug = $base, $i = 2; self::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "$base-$i";
        }

        return $slug;
    }
}
