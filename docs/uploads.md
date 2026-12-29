# Uploading PDFs

PDFs arrive in parts of up to 5 MB, or less when PHP accepts less. So a server
with a limit of 2 MB can still take a PDF of 200 MB, and a lost connection costs
one part, not the whole upload.

## Who may upload

Nobody, until your site says so. In the `boot` method of a service provider:

```php
use FlipbookKit\Models\Publication;
use Illuminate\Support\Facades\Gate;

Gate::define('publish-flipbooks', function (User $user, ?Publication $publication = null) {
    return $user->is_admin; // $publication is null for a new publication
});
```

Only signed-in users are asked about. With `$publication` you can decide for each
publication; the list at `/flipbook` then shows only what this person may change.
Whoever passes can also follow the
processing, try a failed step again, and see versions that are not online yet.
An upload can be continued only by the person who began it.

People who are not signed in are led to the route that is named `login`. If your site has
none, Laravel answers with an error (`Route [login] not defined`); say where to sign in with
[`redirectGuestsTo`](https://laravel.com/docs/authentication#redirecting-unauthenticated-users).

## The page

`/flipbook/new` has a form for publishers. It uploads the PDF, shows how the
processing goes, and then links to the [page for readers](reading.md) and to the
[settings](access.md#changing-it). The publisher chooses whether the PDF is
published at once or kept as a draft, and may close the page once the upload is
complete. The list at `/flipbook` leads back to it as long as something is left
to do.

Where the server has no Ghostscript or Poppler, this page also counts the pages
and makes the text and the cover, in the browser. It says so, and must stay open
for that. If it was closed too early, opening the same address again finishes the
work. The text is less exact than Poppler's, above all in Arabic: joined letters
can change places.

The page needs the scripts in your public folder: see [reading.md](reading.md).

## Replacing a PDF

In the dashboard, "PDF" lists every PDF that a publication has had, with a button
to replace it. The old one stays online until the new one is ready, and for good
when the new one fails. The address, articles and links stay the same.

Articles whose first page has the same words at the same place are left alone. The
others are marked, with the page where they seem to begin now; until the publisher
confirms, their links open the page they had. An older PDF can be put online
again, and its articles then go back to their pages. Somebody who is reading the
old PDF meanwhile is asked to load the page again.

## In a page of your own

The published `uploader.js` needs no other package, and `complete.js` does the
work described above:

```js
import { upload } from '/vendor/flipbook/uploader.js';
import { complete } from '/vendor/flipbook/complete.js';

const version = await upload(input.files[0], {
  title: 'Spring issue',
  direction: 'ltr',                     // or 'rtl'
  state: 'published',                   // 'draft' when left out, or 'private'
  // publication: 12,                   // to replace the PDF of a publication
  onProgress: (share) => { bar.value = share; },
});
// When GET versions/{id}/status says "ready" and its list "wanted" is not empty:
await complete(version.id);
```

It waits out lost connections. After a reload of the page, choosing the same
file again goes on where the upload stopped, for 24 hours
(`FLIPBOOK_UPLOAD_KEEP_HOURS`). When it gives up, it throws an `UploadError` with
a `code` and, where the server gave one, a message for the publisher.

## Addresses

They begin with `/flipbook` (`FLIPBOOK_PREFIX`), use the `web` middleware and
answer in JSON.

| Address | Purpose |
|---|---|
| `GET /flipbook` | The page with all publications |
| `GET /flipbook/new` | The page with the form |
| `GET publications/{id}/edit` | The page with the settings |
| `POST uploads` | Begin or continue: `name`, `bytes`, `modified`, `title`, `direction`, `state`, `publication`, `part_bytes` |
| `GET uploads/{id}` | Which parts have arrived |
| `POST uploads/{id}/parts/{number}` | One part, as a form with `part` and its `sha256` |
| `POST uploads/{id}/finish` | Done: the `sha256` of the whole file |
| `DELETE uploads/{id}` | Give up |
| `GET publications/{id}`, `PATCH publications/{id}` | Who may read it, and from when: see [access.md](access.md) |
| `GET publications/{id}/pdf` | The page with all PDFs of a publication |
| `POST versions/{id}/online` | Show readers this PDF |
| `DELETE versions/{id}` | Delete a PDF that is not online |
| `GET versions/{id}/status` | Progress, and the message of a failure |
| `POST versions/{id}/retry`, `skip` | After a failure |
| `POST versions/{id}/page-count`, `pages/{number}`, `cover` | From the browser, where the server has no Ghostscript or Poppler |
| `GET versions/{id}/source` | For readers: the address of the PDF, when it stops working, and the sizes of the pages. Publishers can add `?original=1` |
| `GET versions/{id}/pages/{number}/text` | For readers: the text of a page. Empty when it cannot be read reliably |
| `GET versions/{id}/files/{file}` | `document.pdf`, `cover.jpg` or `share.jpg`, with `?download=1` as a file to save. For publishers also `original.pdf` |

Every request can be repeated safely.

## Good to know

- Some proxies accept less than PHP does (nginx: 1 MB, unless
  `client_max_body_size` is set). The uploader notices and sends smaller parts.
- The parts are put together during the last request. On S3 that includes
  sending the whole PDF there.
- The parts wait on the disk `local`. A site with several web servers needs a
  disk that all of them share: `FLIPBOOK_UPLOADS_DISK`.
- Uploads that were given up are removed by `flipbook:clean`, which Laravel's
  scheduler runs every hour, and whenever somebody begins a new upload.
