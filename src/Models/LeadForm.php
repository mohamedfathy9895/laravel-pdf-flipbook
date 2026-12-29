<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The questions that readers of a publication are asked, and when.
 *
 * @property int $id
 * @property int $publication_id
 * @property bool $active
 * @property string $place "open", "page" or "download"
 * @property int $free_pages with "page": how many can be read before
 * @property bool $required whether reading goes on only after it
 * @property string|null $title
 * @property string|null $text
 * @property string|null $button
 * @property array<string, string> $ask "off", "optional" or "required", for each of FIELDS. The email address is always asked for
 * @property string|null $question of the publisher's own
 * @property string|null $consent beside a box that the reader may tick
 * @property bool $consent_required
 * @property bool $tracking whether readers are asked if their visits may be shown with their name
 * @property string|null $privacy_url
 * @property string|null $mail_to
 * @property string|null $webhook_url
 * @property string|null $webhook_secret
 * @property Publication $publication
 */
final class LeadForm extends Model
{
    public const PLACES = ['open', 'page', 'download'];

    public const FIELDS = ['name', 'company', 'phone'];

    protected $table = 'flipbook_lead_forms';

    protected $guarded = [];

    protected $hidden = ['webhook_secret'];

    protected $attributes = ['active' => false, 'place' => 'page', 'free_pages' => 3, 'required' => true, 'ask' => '{"name":"optional","company":"off","phone":"off"}', 'consent_required' => false, 'tracking' => false];

    protected $casts = ['publication_id' => 'integer', 'active' => 'boolean', 'free_pages' => 'integer', 'required' => 'boolean', 'ask' => 'array', 'consent_required' => 'boolean', 'tracking' => 'boolean'];

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /**
     * How many pages can be read before the form was sent, or null when it closes
     * none. A PDF that was read cannot be kept from being saved, so a form before
     * the download closes nothing either.
     */
    public function freePages(): ?int
    {
        return ! $this->active || ! $this->required || $this->place === 'download' ? null
            : ($this->place === 'open' ? 0 : $this->free_pages);
    }
}
