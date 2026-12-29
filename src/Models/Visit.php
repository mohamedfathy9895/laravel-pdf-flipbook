<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Somebody read a publication once. Removed after "keep_days"; the daily totals stay.
 *
 * @property int $id
 * @property string $token known to the browser of the reader only
 * @property int $publication_id
 * @property int $version_id
 * @property int|null $article_id whose address was opened
 * @property string $day on which it began
 * @property int $started_at in Unix seconds
 * @property string $reader see Recorder::reader()
 * @property string|null $person null for readers who are not named
 * @property string|null $person_name
 * @property int|null $lead_id
 * @property string|null $referrer
 * @property int $seconds
 * @property int $last_page
 * @property int $actions how many were counted
 * @property bool $totalled whether the daily totals hold it
 */
final class Visit extends Model
{
    /** After so many seconds, whoever still reads begins another visit. No day changes later than that. */
    public const LONGEST = 6 * 3600;

    public $timestamps = false;

    protected $table = 'flipbook_visits';

    protected $guarded = [];

    protected $casts = ['publication_id' => 'integer', 'version_id' => 'integer', 'started_at' => 'integer', 'seconds' => 'integer', 'last_page' => 'integer', 'actions' => 'integer', 'totalled' => 'boolean'];

    /** @return HasMany<PageView, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(PageView::class);
    }

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }
}
