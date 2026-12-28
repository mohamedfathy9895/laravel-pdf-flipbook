<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A name that a publication or an article had: see HasAddress.
 *
 * @property int $scope
 * @property string $slug
 * @property int $publication_id
 * @property int|null $article_id
 */
final class Redirect extends Model
{
    public $timestamps = false;

    protected $table = 'flipbook_redirects';

    protected $guarded = [];

    protected $casts = ['scope' => 'integer', 'publication_id' => 'integer', 'article_id' => 'integer'];
}
