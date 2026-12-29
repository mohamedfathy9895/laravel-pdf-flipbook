# Settings

Most are lines in `.env`. For the others, copy the file and change it:

```
php artisan vendor:publish --tag=flipbook-config
```

`php artisan flipbook:doctor` checks what can be checked.

| `.env` | Default | |
|---|---|---|
| **Limits** | | |
| `FLIPBOOK_MAX_MEGABYTES` | `200` | The largest PDF |
| `FLIPBOOK_MAX_PAGES` | `1000` | The most pages |
| `FLIPBOOK_MAX_VIDEO_MEGABYTES` | `500` | The largest [video](videos.md) |
| **Programs** | | Empty to do without one |
| `FLIPBOOK_GHOSTSCRIPT` | `gs` | |
| `FLIPBOOK_GHOSTSCRIPT_TIMEOUT` | `600` | The longest run, in seconds |
| `FLIPBOOK_PDFTOTEXT`, `FLIPBOOK_PDFINFO`, `FLIPBOOK_PDFTOPPM` | the same names | Poppler |
| `FLIPBOOK_POPPLER_TIMEOUT` | `300` | |
| `FLIPBOOK_COMPRESS_ABOVE_MEGABYTES` | `20` | Larger PDFs get a smaller copy for the web |
| **[Processing](processing.md)** | | |
| `FLIPBOOK_PROCESSING` | `cron` | Or `queue` |
| `FLIPBOOK_PROCESSING_SECONDS` | `50` | How long one run of cron begins new steps |
| `FLIPBOOK_QUEUE_CONNECTION`, `FLIPBOOK_QUEUE` | those of your site | For `queue` |
| **[Files](storage.md)** | | |
| `FLIPBOOK_DISK` | `local` | |
| `FLIPBOOK_FOLDER` | `flipbook` | The folder on it |
| `FLIPBOOK_LINK_MINUTES` | `60` | How long links to S3 work |
| `FLIPBOOK_UPLOADS_DISK` | `local` | For the parts of uploads |
| `FLIPBOOK_UPLOAD_PART_MEGABYTES` | `5` | The largest part |
| `FLIPBOOK_UPLOAD_KEEP_HOURS` | `24` | How long an upload may rest |
| **[Reading](reading.md)** | | |
| `FLIPBOOK_NAME` | `APP_NAME` | In the corner |
| `FLIPBOOK_LOGO` | | An image in its place |
| `FLIPBOOK_THEME` | `auto` | `light`, `dark`, or your own |
| `FLIPBOOK_SHARE`, `FLIPBOOK_PRINT`, `FLIPBOOK_DOWNLOAD` | `true` | Whether readers see the button |
| **[Other websites](embedding.md)** | | |
| `FLIPBOOK_EMBED_DOMAINS` | `*` | Which may show publications |
| **[Statistics](statistics.md)** | | |
| `FLIPBOOK_STATISTICS` | `true` | |
| `FLIPBOOK_STATISTICS_KEEP_DAYS` | `90` | How long single visits are kept |
| `FLIPBOOK_NAME_SIGNED_IN` | `false` | Whether publishers see who read what |
| **[Forms](leads.md)** | | |
| `FLIPBOOK_PRIVATE_WEBHOOKS` | `false` | Whether webhooks may lead into your network |
| **Addresses** | | |
| `FLIPBOOK_PREFIX` | `flipbook` | Of the dashboard and all requests |
| `FLIPBOOK_READER_PREFIX` | `read` | Of the pages for readers |
| `FLIPBOOK_SHORT_PREFIX` | `s` | Of short links |

Only in the file:

| `config/flipbook.php` | Default | |
|---|---|---|
| `compression.dpi`, `compression.jpeg_quality` | `150`, `75` | How far images are made smaller |
| `reader.networks` | `null` | Which [networks](sharing.md) are offered |
| `leads.destinations` | mail and webhook | Where [answers](leads.md) are sent |
| `routes.middleware` | `['web']` | Around every address. It must begin a session |
