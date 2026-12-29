<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A lead on its way to a destination: see FlipbookKit\Leads\Deliveries.
 *
 * @property int $id
 * @property int $lead_id
 * @property string $destination
 * @property int $tries
 * @property int|null $next_at in Unix seconds; null when it arrived or was given up
 * @property int|null $done_at
 * @property string|null $error
 * @property Lead $lead
 */
final class Delivery extends Model
{
    public $timestamps = false;

    protected $table = 'flipbook_deliveries';

    protected $guarded = [];

    protected $casts = ['lead_id' => 'integer', 'tries' => 'integer', 'next_at' => 'integer', 'done_at' => 'integer'];

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
