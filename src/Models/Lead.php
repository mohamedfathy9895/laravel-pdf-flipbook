<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a reader entered in a form.
 *
 * @property int $id
 * @property int $publication_id
 * @property int|null $article_id whose address was opened
 * @property int|null $page that was open
 * @property string $email
 * @property string|null $name
 * @property string|null $company
 * @property string|null $phone
 * @property string|null $question as it was asked then
 * @property string|null $answer
 * @property string|null $consent the text that the reader agreed to, or null
 * @property string|null $tracking the text with which the reader agreed to be named in the statistics, or null
 * @property string $language
 * @property \Illuminate\Support\Carbon $created_at
 * @property Publication $publication
 */
final class Lead extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'flipbook_leads';

    protected $guarded = [];

    protected $casts = ['publication_id' => 'integer', 'article_id' => 'integer', 'page' => 'integer'];

    protected static function booted(): void
    {
        // The visits stay, without the name.
        self::deleted(static fn (self $lead) => Visit::query()->where('lead_id', $lead->id)->update(['person' => null, 'person_name' => null, 'lead_id' => null]));
    }

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /** @return HasMany<Delivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }
}
