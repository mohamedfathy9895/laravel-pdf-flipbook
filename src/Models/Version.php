<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded PDF of a publication, with the files made from it.
 *
 * @property int $id
 * @property int $publication_id
 * @property int $number
 * @property VersionStatus $status
 * @property string $disk
 * @property string $original_path
 * @property int $original_bytes
 * @property string|null $web_path the compressed copy, when there is one
 * @property int|null $web_bytes
 * @property string|null $cover_path
 * @property int|null $page_count null when no tool could tell
 */
final class Version extends Model
{
    protected $table = 'flipbook_versions';

    protected $fillable = [
        'number', 'status', 'disk', 'original_path', 'original_bytes', 'web_path', 'web_bytes', 'cover_path', 'page_count',
    ];

    protected $attributes = ['status' => 'pending'];

    protected $casts = [
        'number' => 'integer', 'status' => VersionStatus::class, 'original_bytes' => 'integer',
        'web_bytes' => 'integer', 'page_count' => 'integer',
    ];

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class)->orderBy('number');
    }
}
