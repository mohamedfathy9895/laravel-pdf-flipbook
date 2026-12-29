<?php

declare(strict_types=1);

return [

    /*
    | Uploads beyond these limits are refused with a clear message.
    */
    'limits' => [
        'max_megabytes' => (int) env('FLIPBOOK_MAX_MEGABYTES', 200),
        'max_pages' => (int) env('FLIPBOOK_MAX_PAGES', 1000),
        'max_video_megabytes' => (int) env('FLIPBOOK_MAX_VIDEO_MEGABYTES', 500),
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
    | The disk for PDFs and the files made from them, and the folder on it. The
    | disk may be S3 or compatible: see docs/storage.md. Readers then get links
    | that stop working after "link_minutes"; the viewer asks for a new one.
    */
    'storage' => [
        'disk' => env('FLIPBOOK_DISK', 'local'),
        'folder' => env('FLIPBOOK_FOLDER', 'flipbook'),
        'link_minutes' => (float) env('FLIPBOOK_LINK_MINUTES', 60),
    ],

    /*
    | PDFs arrive in parts, so that a lost connection costs little and the
    | upload limits of PHP do not matter.
    | "disk"             - for the parts. Sites with several web servers need a
    |                      disk that all of them share.
    | "part_megabytes"   - the largest part. PHP's own limits can make it smaller.
    | "keep_hours"       - how long an upload may rest before it is removed.
    */
    'uploads' => [
        'disk' => env('FLIPBOOK_UPLOADS_DISK', 'local'),
        'part_megabytes' => (int) env('FLIPBOOK_UPLOAD_PART_MEGABYTES', 5),
        'keep_hours' => (int) env('FLIPBOOK_UPLOAD_KEEP_HOURS', 24),
    ],

    /*
    | The page on which publications are read.
    | "name"     - in the corner, with a link to your site. APP_NAME by default.
    | "logo"     - an image in its place, such as "/images/logo.svg".
    | "theme"    - "auto" follows the device of the reader, "light" or "dark".
    | "share"    - whether readers are offered links, QR codes and other sites.
    | "networks" - which sites, such as ["whatsapp", "email"]. Null means all.
    | "print", "download" - whether readers are offered this. Hiding the buttons
    |                       does not protect a PDF.
    */
    'reader' => [
        'name' => env('FLIPBOOK_NAME'),
        'logo' => env('FLIPBOOK_LOGO'),
        'theme' => env('FLIPBOOK_THEME', 'auto'),
        'share' => (bool) env('FLIPBOOK_SHARE', true),
        'networks' => null,
        'print' => (bool) env('FLIPBOOK_PRINT', true),
        'download' => (bool) env('FLIPBOOK_DOWNLOAD', true),
    ],

    /*
    | Showing publications inside other sites: see docs/embedding.md.
    | "domains" - which sites may do that: "*" for all, or "example.com" and
    |             "*.example.org", separated by commas. Empty means none but
    |             your own.
    */
    'embedding' => [
        'domains' => env('FLIPBOOK_EMBED_DOMAINS', '*'),
    ],

    /*
    | What is read, for how long, and from where: see docs/statistics.md.
    | "keep_days"      - after so many days single visits are removed. Totals of
    |                    each day stay.
    | "name_signed_in" - whether publishers see the names of readers who are
    |                    signed in. Tell your readers about it.
    */
    'statistics' => [
        'enabled' => (bool) env('FLIPBOOK_STATISTICS', true),
        'keep_days' => (int) env('FLIPBOOK_STATISTICS_KEEP_DAYS', 90),
        'name_signed_in' => (bool) env('FLIPBOOK_NAME_SIGNED_IN', false),
    ],

    /*
    | Forms for readers, and where their answers are sent: see docs/leads.md.
    | "destinations"     - classes like FlipbookKit\Leads\Destinations\Mail.
    | "private_webhooks" - whether webhooks may lead into the network of this
    |                      server. Publishers could then reach what is meant to
    |                      be closed.
    */
    'leads' => [
        'destinations' => [
            FlipbookKit\Leads\Destinations\Mail::class,
            FlipbookKit\Leads\Destinations\Webhook::class,
        ],
        'private_webhooks' => (bool) env('FLIPBOOK_PRIVATE_WEBHOOKS', false),
    ],

    /*
    | The addresses of the package. Only signed-in users who pass the gate
    | "publish-flipbooks" can upload. Until your site defines it, nobody can.
    | "prefix" is the page for publishers, and all that is behind it.
    | "reader" comes before the name of a publication: /read/spring-issue
    | "short"  comes before the code of a short link: /s/k7m2xqp
    */
    'routes' => [
        'prefix' => env('FLIPBOOK_PREFIX', 'flipbook'),
        'reader' => env('FLIPBOOK_READER_PREFIX', 'read'),
        'short' => env('FLIPBOOK_SHORT_PREFIX', 's'),
        'middleware' => ['web'],
    ],

];
