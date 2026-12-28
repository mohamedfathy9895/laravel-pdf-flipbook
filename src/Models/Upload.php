<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

/**
 * A PDF or a video that is arriving in parts.
 *
 * @property int $id
 * @property string $token its public name
 * @property string $owner the only person who may continue it
 * @property string $fingerprint
 * @property string $title
 * @property string $direction
 * @property PublicationState $state
 * @property int|null $publication_id null when a new publication is to be made
 * @property int|null $hotspot_id for a video instead of a PDF
 * @property int $bytes
 * @property int $part_bytes size of every part but the last
 * @property string $disk
 * @property int $expires_at
 * @property int|null $claimed_until
 * @property int|null $version_id the result, once complete
 */
final class Upload extends Model
{
    protected $table = 'flipbook_uploads';

    protected $guarded = [];

    protected $casts = [
        'state' => PublicationState::class,
        'publication_id' => 'integer', 'hotspot_id' => 'integer', 'bytes' => 'integer', 'part_bytes' => 'integer', 'expires_at' => 'integer',
        'claimed_until' => 'integer', 'version_id' => 'integer',
    ];

    public function partCount(): int
    {
        return intdiv($this->bytes + $this->part_bytes - 1, $this->part_bytes);
    }

    /** How large a part must be. */
    public function sizeOf(int $number): int
    {
        return min($this->part_bytes, $this->bytes - $number * $this->part_bytes);
    }

    public function parts(): Builder
    {
        return $this->getConnection()->table('flipbook_upload_parts')->where('upload_id', $this->id);
    }

    /** @return list<int> */
    public function received(): array
    {
        return $this->parts()->orderBy('number')->pluck('number')->map(static fn ($n): int => (int) $n)->all();
    }

    /** The parts are kept in a folder of their own, so that it can be removed as a whole. */
    public function folder(): string
    {
        return ltrim(trim((string) config('flipbook.storage.folder'), '/')."/uploads/{$this->token}", '/');
    }
}
