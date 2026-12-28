<?php

declare(strict_types=1);

return [

    /*
    | Uploads beyond these limits are refused with a clear message.
    */
    'limits' => [
        'max_megabytes' => (int) env('FLIPBOOK_MAX_MEGABYTES', 200),
        'max_pages' => (int) env('FLIPBOOK_MAX_PAGES', 1000),
    ],

    /*
    | Programs installed on the server. Leave one empty to do without it.
    | "timeout" is the longest a single run may take, in seconds.
    */
    'ghostscript' => [
        'binary' => env('FLIPBOOK_GHOSTSCRIPT', 'gs'),
        'timeout' => (int) env('FLIPBOOK_GHOSTSCRIPT_TIMEOUT', 600),
    ],
    'poppler' => [
        'pdftotext' => env('FLIPBOOK_PDFTOTEXT', 'pdftotext'),
        'pdfinfo' => env('FLIPBOOK_PDFINFO', 'pdfinfo'),
        'pdftoppm' => env('FLIPBOOK_PDFTOPPM', 'pdftoppm'),
        'timeout' => (int) env('FLIPBOOK_POPPLER_TIMEOUT', 300),
    ],

    /*
    | PDFs larger than "above_megabytes" are compressed for the web. The
    | original is always kept.
    */
    'compression' => [
        'above_megabytes' => (int) env('FLIPBOOK_COMPRESS_ABOVE_MEGABYTES', 20),
        'dpi' => 150,
        'jpeg_quality' => 75,
    ],

    /*
    | How uploaded PDFs are processed:
    | "cron"  - by Laravel's scheduler, or by calling "flipbook:process" from
    |           cron. Nothing has to run all the time.
    | "queue" - by a queue worker that is always running.
    | "seconds" is how long one cron run keeps starting new steps.
    */
    'processing' => [
        'mode' => env('FLIPBOOK_PROCESSING', 'cron'),
        'seconds' => (int) env('FLIPBOOK_PROCESSING_SECONDS', 50),
        'connection' => env('FLIPBOOK_QUEUE_CONNECTION'),
        'queue' => env('FLIPBOOK_QUEUE'),
    ],

    /*
    | The disk for new uploads, and the folder on it for the files made from them.
    */
    'storage' => [
        'disk' => env('FLIPBOOK_DISK', 'local'),
        'folder' => env('FLIPBOOK_FOLDER', 'flipbook'),
    ],

];
