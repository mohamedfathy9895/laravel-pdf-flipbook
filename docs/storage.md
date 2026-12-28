# Where files are kept

By default PDFs are kept on the server, on the disk `local`. The site sends them
to readers itself, in parts, so that the first pages open before the whole PDF
has arrived.

## S3 and compatible storage

```
composer require league/flysystem-aws-s3-v3
```

Set up a disk in `config/filesystems.php`, as described in the Laravel
documentation, and choose it in `.env`:

```
FLIPBOOK_DISK=s3
```

Keep the bucket private. Readers get signed links straight to the storage, which
stop working after 60 minutes (`FLIPBOOK_LINK_MINUTES`). The viewer asks the site
for a new one by itself, so reading can go on for longer. Someone who has a link
can use it until it runs out.

### Let browsers read from the bucket (CORS)

Browsers read files from another host only if that host allows it. Give the
bucket these rules, with the address of your own site:

```json
[
    {
        "AllowedOrigins": ["https://www.example.com"],
        "AllowedMethods": ["GET", "HEAD"],
        "AllowedHeaders": ["Range"],
        "ExposeHeaders": ["Accept-Ranges", "Content-Length", "Content-Range", "ETag"],
        "MaxAgeSeconds": 3600
    }
]
```

On Amazon S3 this is under *Permissions*, *Cross-origin resource sharing*.

Then run `php artisan flipbook:doctor`. It fetches part of a file as a browser
would, and says what is wrong.

## Other disks

Any other Laravel disk works too. The site then passes the files on, which is
slower, because it reads a file from its beginning to reach a later part.

## Changing the disk

New uploads go to the new disk. Every version remembers its own disk, so older
publications can still be read as long as their disk stays in
`config/filesystems.php`.

## Deleting

Deleting a `Publication` or a `Version` model deletes its files as well. A
deletion with a query (`Publication::query()->delete()`) does not.
