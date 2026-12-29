<?php

declare(strict_types=1);

namespace FlipbookKit\Events;

use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;

/**
 * A reader used a button for sharing. Whether something was then sent is not
 * known. Needs statistics to be switched on.
 */
final readonly class ArticleShared
{
    /**
     * @param  Article|null  $article  null when the publication itself was open
     * @param  string  $network  such as "whatsapp", or "copy", "device" and "qr"
     */
    public function __construct(public Publication $publication, public ?Article $article, public string $network) {}
}
