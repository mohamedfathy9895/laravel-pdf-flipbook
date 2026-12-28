<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Something readers can open. Its PDF may be replaced: each upload is a Version.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string $direction "ltr" or "rtl"
 * @property PublicationState $state as stored: see stateNow()
 * @property int|null $published_at in Unix seconds; in the future while it is scheduled
 * @property string|null $password_hash
 * @property int|null $current_version_id
 * @property Version|null $currentVersion
 * @property Version|null $latestVersion the last one uploaded, whether or not it is online
 */
final class Publication extends Model
{
    protected $table = 'flipbook_publications';

    protected $fillable = ['title', 'slug', 'direction', 'state'];

    protected $hidden = ['password_hash'];

    protected $attributes = ['direction' => 'ltr', 'state' => 'draft'];

    protected $casts = [
        'state' => PublicationState::class, 'published_at' => 'integer', 'current_version_id' => 'integer',
    ];

    protected static function booted(): void
    {
        self::creating(function (self $publication): void {
            $publication->slug = self::freeSlug($publication->slug ?? $publication->title);
        });
        self::saving(static function (self $publication): void {
            if ($publication->state === PublicationState::Scheduled) {
                throw new InvalidArgumentException('A publication is scheduled by publish() with a date.');
            }
            if ($publication->state === PublicationState::Published) {
                $publication->published_at ??= now()->getTimestamp();
            }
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

    /** @return HasOne<Version, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(Version::class)->ofMany('number', 'max');
    }

    /** Decided by the date, so nothing has to run when the time comes. */
    public function stateNow(): PublicationState
    {
        return $this->state === PublicationState::Published && $this->published_at > now()->getTimestamp()
            ? PublicationState::Scheduled : $this->state;
    }

    /** Whether everybody may read it now, and search engines may list it. */
    public function isPublic(): bool
    {
        return $this->stateNow() === PublicationState::Published && $this->password_hash === null;
    }

    /**
     * Save it afterwards. Without a date it is published now, unless it was
     * published before: then it keeps its date.
     */
    public function publish(?DateTimeInterface $at = null): self
    {
        $now = now()->getTimestamp();
        $this->state = PublicationState::Published;
        $this->published_at = $at?->getTimestamp() ?? min($this->published_at ?? $now, $now);

        return $this;
    }

    /** Save it afterwards. Null takes the password away. */
    public function protectWith(#[SensitiveParameter] ?string $password): self
    {
        $this->password_hash = $password === null ? null : password_hash($password, PASSWORD_DEFAULT);

        return $this;
    }

    public function hasPassword(#[SensitiveParameter] string $password): bool
    {
        return $this->password_hash !== null && password_verify($password, $this->password_hash);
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
