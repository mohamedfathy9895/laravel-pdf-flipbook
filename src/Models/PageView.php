<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How long a page was seen during a visit.
 *
 * @property int $visit_id
 * @property int $page
 * @property int $seconds
 */
final class PageView extends Model
{
    public $timestamps = false;

    protected $table = 'flipbook_page_views';

    protected $guarded = [];

    protected $casts = ['page' => 'integer', 'seconds' => 'integer'];
}
