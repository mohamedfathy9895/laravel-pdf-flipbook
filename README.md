# Laravel PDF Flipbook

Turn a PDF into a flipbook on your own server: a magazine, report or catalogue whose pages
turn, and whose articles can be searched, shared and measured. Left to right and right to
left, in English and Arabic.

**[Try it: two sample magazines](https://mohamedfathy9895.github.io/laravel-pdf-flipbook/)**

![A magazine opens, its pages turn, a word is searched, and an Arabic magazine turns the other way](docs/images/flipbook.gif)

Two parts that also work alone:

- **A viewer** for any web page: one script, no framework. [How to use it](docs/viewer.md)
- **A Laravel package** around it: uploads, dashboard, articles, statistics, forms.

## What it does

**For readers.** Pages that turn with a finger, the mouse or the keys, or one long scroll.
[Search](docs/search.md) that finds words in all their spellings, also in Arabic. Sentences
to quote, with a link that opens the page and colours the words. Articles as plain text.
Printing, full screen, QR codes, and a book that remembers where one stopped.

**For publishers.** Drafts, dates, passwords and [private publications](docs/access.md).
[Articles](docs/articles.md) with their own address, picture and preview on other sites.
[A new PDF](docs/uploads.md#replacing-a-pdf) in the place of the old one, while links,
articles and quotes stay. [Videos on the pages](docs/videos.md). [Showing a publication on
other websites](docs/embedding.md).

**To know your readers.** [Statistics](docs/statistics.md) without cookies: which pages,
articles and searches, for how long, from where. [Forms](docs/leads.md) before the first
page, after some, or before the download, sent on by email or webhook.

**On small servers.** Uploads of hundreds of megabytes where PHP accepts two. A line in
cron instead of a queue worker. No search server, no build step, no other service.
Without Ghostscript and Poppler, the browser of the publisher does their work.

**For everybody.** Built for keys and screen readers and checked by axe against WCAG 2.2 AA,
in light and dark, and under a strict content policy.

## Start with Laravel

You need PHP 8.2 or newer, Laravel 12 or 13, a database (SQLite, MySQL, MariaDB or
PostgreSQL; tested with MySQL 8.4, MariaDB 11.4 and PostgreSQL 17), and a site where people
can sign in, such as one made with a [starter kit](https://laravel.com/docs/starter-kits) of
Laravel.

```
composer require mohamedfathy9895/laravel-pdf-flipbook
php artisan migrate
php artisan vendor:publish --tag=flipbook-assets
```

Say who may publish, in the `boot` method of `app/Providers/AppServiceProvider.php`:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('publish-flipbooks', fn (User $user) => $user->email === 'you@example.com');
```

Let Laravel's scheduler run, if it does not yet: one line in cron on a server, or
`php artisan schedule:work` on your own computer.

```
* * * * * cd /path/to/site && php artisan schedule:run >> /dev/null 2>&1
```

With SQLite, also set `CACHE_STORE=file` in `.env`: a new Laravel site keeps its cache in the
database, and SQLite then refuses some requests when several people read at once.

Then sign in, open `/flipbook/new` and choose a PDF.

`php artisan flipbook:doctor` tells what your server has, what is missing, and how to add
it. Ghostscript and Poppler are worth installing: they make large PDFs smaller and read
their text more exactly (on Debian and Ubuntu `apt install ghostscript poppler-utils`).

## Start with the viewer alone

With a bundler: `npm install pdf-flipbook-viewer`, as [its own page](packages/viewer/README.md)
shows. Without one, put the folder `resources/dist` on your site, which holds the built files:

```html
<link rel="stylesheet" href="/flipbook/flipbook.css">
<div id="book" style="height: 90vh"></div>
<script type="module">
  import { read } from '/flipbook/flipbook.js';

  read(document.getElementById('book'), { pdf: '/spring-issue.pdf', title: 'Spring issue' });
</script>
```

`sh docker/build-demo.sh` makes a folder `demo/site` with [two sample magazines](https://mohamedfathy9895.github.io/laravel-pdf-flipbook/),
for any web server.

## Good to know before you choose it

- **It is young.** This is the first version. [What was tested, and what was
  not](docs/test-status.md) is written down for each part.
- **Whoever can read a PDF can save it.** Leaving out the download button protects nothing.
  Passwords, private publications and forms do keep a PDF on the server until somebody may
  read it.
- **Scanned PDFs have no text**, so there is nothing to search or quote in them, unless you
  run text recognition first.
- **Some Arabic PDFs do not say which letters they show.** Such pages are recognised and
  left out of the search, instead of filling it with nonsense.

## Documentation

[All pages](docs/README.md), among them [settings](docs/configuration.md),
[events](docs/events.md), [addresses](docs/http.md) and [the viewer](docs/viewer.md).
What changed: [CHANGELOG.md](CHANGELOG.md). From one version to the next:
[UPGRADING.md](UPGRADING.md).

## What comes next

1. A plugin for WordPress
2. Text recognition for scanned PDFs
3. A search over all publications
4. More languages

Something else matters more to you? Open an issue. There are also
[tasks to begin with](docs/starter-issues.md), and [CONTRIBUTING.md](CONTRIBUTING.md) shows
how a language, a theme or a network is one new file.

## Licence

[MIT](LICENSE). The viewer contains [page-flip](https://github.com/Nodlik/StPageFlip) and
[uqr](https://github.com/unjs/uqr) and comes with [PDF.js](https://mozilla.github.io/pdf.js/):
see [their licences](packages/viewer/NOTICES.md). Ghostscript (AGPL) and Poppler (GPL) are
programs of your server and not part of this package.
