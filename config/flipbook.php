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

];
