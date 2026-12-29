# Addresses

Below `/flipbook` (`FLIPBOOK_PREFIX`), through the `web` middleware. Requests with
`Accept: application/json` get errors in JSON too, with `message` and, for wrong input,
`errors`. Every request of a publisher needs Laravel's CSRF token, as a header
`X-CSRF-TOKEN` or from its cookie; the published `uploader.js` does that by itself.

Numbers in braces are ids. Whoever may not do something gets "not found" (404), as if it
did not exist, or 401 when signed out. Only `/flipbook` and `/flipbook/new` say openly that
they are for publishers (403).

## For publishers

People who pass the gate [`publish-flipbooks`](uploads.md#who-may-upload).

| Address | |
|---|---|
| `GET /flipbook` | All publications |
| `GET new` | The form for uploads |
| `GET publications/{publication}/edit`, `articles`, `videos`, `share`, `pdf`, `leads`, `statistics` | The pages of a publication |
| `POST uploads`, `GET uploads/{token}`, `POST uploads/{token}/parts/{number}`, `POST uploads/{token}/finish`, `DELETE uploads/{token}` | [Uploading](uploads.md#addresses) |
| `GET publications/{publication}`, `PATCH publications/{publication}`, `DELETE publications/{publication}` | [Its settings](access.md#changing-it) |
| `GET versions/{version}/status`, `POST versions/{version}/retry`, `POST versions/{version}/skip` | [Processing](processing.md) |
| `POST versions/{version}/online`, `DELETE versions/{version}` | Earlier PDFs |
| `POST versions/{version}/page-count`, `POST versions/{version}/pages/{number}`, `POST versions/{version}/cover` | From the browser, without Ghostscript and Poppler |
| `GET publications/{publication}/articles.json`, `POST publications/{publication}/articles`, `PATCH articles/{article}`, `DELETE articles/{article}`, `POST articles/{article}/image` | [Articles](articles.md#addresses) |
| `POST publications/{publication}/videos`, `PATCH videos/{video}`, `DELETE videos/{video}` | [Videos](videos.md#addresses) |
| `GET publications/{publication}/statistics.csv?days=30` | [Statistics](statistics.md) for spreadsheets |
| `POST publications/{publication}/statistics/forget` | Takes a name out of them |
| `POST publications/{publication}/form` | The settings of the [form](leads.md) |
| `GET publications/{publication}/leads.csv`, `POST publications/{publication}/leads/retry`, `POST leads/{lead}/delete` | Its answers |

## For readers

Open to whoever may [read the publication](access.md). When its [form](leads.md) was not
sent yet, pages behind it answer 403. These need no CSRF token.

| Address | |
|---|---|
| `GET versions/{version}/source` | The address of the PDF, when it stops working (`expires_in`), and the sizes of its pages |
| `GET versions/{version}/files/{file}` | `document.pdf`, `cover.jpg`, `share.jpg`, or `preview.pdf` with the free pages |
| `GET versions/{version}/pages/{number}/text`, `words`, `reading` | The text of a page; its words with their places; the article to which it belongs |
| `GET versions/{version}/search?q=river` | Pages with these words. 300 a minute |
| `GET articles/{article}/{file}` | `image.jpg` and `share.jpg` |
| `GET videos/{video}/file` | A video that was uploaded |
| `POST publications/{publication}/links` | A [short link](sharing.md#short-links): `article`, `page`. 60 a minute |
| `POST publications/{publication}/quotes` | A [quote](search.md#quotes): `version`, `page`, `first`, `last`. 60 a minute |
| `POST publications/{publication}/leads` | The answers to the form. 10 a minute |
| `POST versions/{version}/visits` | What was read, for the statistics. 120 a minute |
| `GET check` | For `flipbook:doctor`, with a signature |

A version that is no longer online answers 410 to somebody who may read the new one.

## Pages

| Address | |
|---|---|
| `GET /read/{publication}`, `GET /read/{publication}/{article}` | [The page for readers](reading.md), with `?page=`, `?quote=` or [`?embed=1`](embedding.md#choices) |
| `POST /read/{publication}`, `POST /read/{publication}/{article}` | The password |
| `GET /read/{publication}/cover.jpg` | Always leads to the cover of today |
| `GET /read/sitemap.xml` | [For search engines](reading.md#addresses-and-search-engines) |
| `GET /read/oembed.json?url=` | [oEmbed](embedding.md#oembed) |
| `GET /s/{code}` | [Short links](sharing.md#short-links) |

`FLIPBOOK_READER_PREFIX` and `FLIPBOOK_SHORT_PREFIX` change `read` and `s`.
