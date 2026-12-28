# Processing uploaded PDFs

After an upload, a PDF goes through five steps:

| Step | What it does | Needs |
|---|---|---|
| check | Refuses files that are not PDFs, are damaged, protected or too large, and counts the pages | Poppler or Ghostscript, for the count |
| text | Reads the words and their places, from the original | Poppler |
| compress | Makes a smaller copy for the web; the original is kept | Ghostscript |
| cover | Draws page 1 | Ghostscript or Poppler |
| share | Makes the 1200 × 630 image for link previews | GD extension of PHP |

A missing program never stops a publication. The PDF is published as it is.

Run `php artisan flipbook:doctor` to see what your server has and how to add
what is missing. It returns an error code when publishing cannot work.

## With cron (the default)

Nothing has to run all the time, so this suits shared hosting. If your site
already runs Laravel's scheduler, there is nothing to do. Otherwise add one line
to cron:

```
* * * * * cd /path/to/site && php artisan schedule:run >> /dev/null 2>&1
```

You can also call the command yourself, for example when your host allows cron
only every 15 minutes:

```
*/15 * * * * cd /path/to/site && php artisan flipbook:process --max-time=840 >> /dev/null 2>&1
```

`--max-time` is how many seconds it keeps starting new steps (50 by default). A
step that has started is always finished, so a run can last longer. A second run
that starts meanwhile sees this and stops at once.

## With a queue worker

```
FLIPBOOK_PROCESSING=queue
FLIPBOOK_QUEUE_CONNECTION=database
FLIPBOOK_QUEUE=default
```

Each step is one job. Keep `php artisan queue:work` running.

## From your own code

Uploads through the browser are handed over by themselves: see
[uploads.md](uploads.md). For a PDF that your site already has:

```php
$processor = app(\FlipbookKit\Processing\Processor::class);

$processor->submit($version); // once, after creating a version
$processor->retry($version);  // again, from the step that failed
$processor->skip($version);   // go on without that step; the check cannot be skipped

$version->status;             // pending, processing, ready or failed
$version->progress;           // 0 to 100
$version->errorMessage();     // for the publisher, in the language of the site
$version->error_log;          // technical detail, for administrators only
```

Events: `FlipbookKit\Events\PublicationProcessed` and
`FlipbookKit\Events\ProcessingFailed`. Both have a `$version`.

## When a run is killed

The step is started again by a later run, once its claim has run out. That takes
up to 25 minutes with the default time limits (the Ghostscript limit, plus the
Poppler limit, plus 10 minutes). After three such stops the version has failed,
with a message that the server may have too little memory or time.
