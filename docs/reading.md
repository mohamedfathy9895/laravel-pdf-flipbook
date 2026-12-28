# The page for readers

Every publication that is online has a page: `/read/spring-issue`. It shows the
[viewer](viewer.md) with the name of your site. `?page=5` opens it at page 5.
Who can open it is described in [access.md](access.md).

## Scripts

Browsers load the viewer from your public folder. Copy it there once:

```
php artisan vendor:publish --tag=flipbook-assets
```

After an update of the package this has to be done again, with `--force`. New
Laravel applications do that by themselves: their `composer.json` publishes
`laravel-assets` after every `composer update`, which includes these files.
`php artisan flipbook:doctor` tells when they are missing or old.

They are about 5.5 MB in `public/vendor/flipbook`, most of it fonts and tables of
PDF.js that are loaded only for PDFs that need them.

## Settings

| `.env` | |
|---|---|
| `FLIPBOOK_READER_PREFIX` | What comes before the name in the address: `read` |
| `FLIPBOOK_NAME` | In the corner, with a link to your site. By default `APP_NAME` |
| `FLIPBOOK_LOGO` | An image in its place, such as `/images/logo.svg` |
| `FLIPBOOK_THEME` | `auto` (default), `light` or `dark` |
| `FLIPBOOK_PRINT`, `FLIPBOOK_DOWNLOAD` | `false` hides the button. **This does not protect a PDF:** whoever can read it can also save it |

The buttons speak the language of the application (`app()->getLocale()`), English
or Arabic. Which way the pages turn belongs to each publication.

## Changing the page

```
php artisan vendor:publish --tag=flipbook-views
```

puts it into `resources/views/vendor/flipbook/read.blade.php`. For a page of its
own, a site can define a route for `read/{publication}`, which then takes the
place of ours. `php artisan vendor:publish --tag=flipbook-lang` copies the texts.

## Content policy

Nothing is written into the page itself, so a strict `Content-Security-Policy`
can stay on. What it must allow is listed in [viewer.md](viewer.md). With S3, add
the address of the storage to `connect-src`.

## Screen readers

They get the text that the server read from the PDF. Pages whose fonts cannot be
read reliably are announced as having no text.
