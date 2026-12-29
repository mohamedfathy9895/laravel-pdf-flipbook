# Events

Laravel events, for your own listeners. All are in `FlipbookKit\Events`.

| Event | Holds | When |
|---|---|---|
| `PublicationProcessed` | `$version` | A PDF is ready to be read. Drafts too |
| `ProcessingFailed` | `$version` | A step failed: see `$version->step` and `$version->errorMessage()` |
| `PublicationPublished` | `$publication` | A publisher published it or changed its date, which may be in the future |
| `ArticleShared` | `$publication`, `$article`, `$network` | A reader pressed a button for sharing. `$article` is null for the publication itself. Needs [statistics](statistics.md) |
| `LeadCaptured` | `$lead` | A reader sent a [form](leads.md) |

```php
use FlipbookKit\Events\PublicationProcessed;
use Illuminate\Support\Facades\Event;

Event::listen(function (PublicationProcessed $event) {
    Log::info("Ready: {$event->version->publication->title}");
});
```

The last two run while a reader waits, and the first two during processing. Leave slow work
to a queue (`implements ShouldQueue`). An error in a listener of the first two is reported,
and does not stop the processing.

The viewer in the browser has [its own events](viewer.md#the-open-book), and so does a
publication [on another website](embedding.md#talking-to-it).
