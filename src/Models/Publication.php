<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use DateTimeInterface;
use FlipbookKit\Events\PublicationPublished;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
    use HasAddress;

    protected $table = 'flipbook_publications';

    protected $fillable = ['title', 'slug', 'direction', 'state'];

    protected $hidden = ['password_hash'];

    protected $attributes = ['direction' => 'ltr', 'state' => 'draft'];

    protected $casts = [
        'state' => PublicationState::class, 'published_at' => 'integer', 'current_version_id' => 'integer',
    ];

    protected static function booted(): void
    {
        self::saving(static function (self $publication): void {
            if ($publication->state === PublicationState::Scheduled) {
                throw new InvalidArgumentException('A publication is scheduled by publish() with a date.');
            }
            if ($publication->state === PublicationState::Published) {
                $publication->published_at ??= now()->getTimestamp();
            }
        });
        $tell = static function (self $publication): void {
            if ($publication->state === PublicationState::Published) {
                event(new PublicationPublished($publication));
            }
        };
        self::created($tell);
        self::updated(static function (self $publication) use ($tell): void {
            if ($publication->wasChanged(['state', 'published_at'])) {
                $tell($publication);
            }
        });
        // One by one, because the database would leave their files behind.
        self::deleting(function (self $publication): void {
            $publication->articles()->get()->each->delete();
            $publication->versions()->get()->each->delete();
        });
    }

    /** @return HasMany<Version, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(Version::class);
    }

    /** @return HasMany<Article, $this> in the order of the pages */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class)->orderBy('first_page')->orderBy('id');
    }

    /** @return HasOne<LeadForm, $this> */
    public function leadForm(): HasOne
    {
        return $this->hasOne(LeadForm::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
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

    /**
     * Shows readers this PDF. Articles go back to the pages they had in it, when
     * it was online before; otherwise see FlipbookKit\Articles\Relocator. A new PDF
     * begins with the videos of the one before.
     */
    public function putOnline(Version $version): void
    {
        $this->getConnection()->transaction(function () use ($version): void {
            foreach ($this->articles()->get() as $article) {
                if ($article->version_id === $version->id) {
                    continue;
                }
                $places = $article->places ?? [];
                if ($article->version_id !== null) {
                    $places[$article->version_id] = [$article->first_page, $article->last_page];
                }
                $known = $article->version_id === null ? [$article->first_page, $article->last_page] : $places[$version->id] ?? null;
                $article->forceFill(['places' => $places] + ($known === null ? []
                    : ['version_id' => $version->id, 'first_page' => $known[0], 'last_page' => $known[1]]))->save();
            }
            if ($version->online_at === null) {
                $version->forceFill(['online_at' => now()->getTimestamp()])->save();
                $before = $version->hotspots()->exists() ? null : Version::query()->find($this->current_version_id);
                foreach ($before?->hotspots()->get() ?? [] as $hotspot) {
                    $hotspot->replicate()->version()->associate($version)->save();
                }
            }
            $this->currentVersion()->associate($version)->save();
        });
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
     * Those that everybody may read now: the same as isPublic(), and online.
     *
     * @param  Builder<self>  $query
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('state', PublicationState::Published->value)->where('published_at', '<=', now()->getTimestamp())
            ->whereNull('password_hash')->whereNotNull('current_version_id');
    }

    /** The address for readers. */
    public function url(): string
    {
        return route('flipbook.read', $this->slug);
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

    protected function addressScope(): int
    {
        return 0;
    }

    protected static function redirectColumn(): string
    {
        return 'publication_id';
    }
}
