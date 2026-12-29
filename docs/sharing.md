# Sharing

## For readers

The reading page has a "Share" button. It offers the link to copy, as a QR code to
save, and to send by WhatsApp, Facebook, X, LinkedIn, Telegram, email or, where the
device has such a list, any other program. The link leads to the publication or the
article, or to the page that is open.

These are links only. Nothing is loaded from those sites, and they learn nothing
of a reader who does not press them.

| `config/flipbook.php` | |
|---|---|
| `reader.share`, or `FLIPBOOK_SHARE` | `false` takes the button away |
| `reader.networks` | Which sites, and in which order: `['whatsapp', 'email']`. All by default |

To add a network, copy a file in `packages/viewer/src/networks` and list it in
`index.ts` beside it.

## For publishers and authors

"Share" in the dashboard shows for the publication and for each article: a short
link, the address, a text with title, author and link that can be changed and then
copied or sent by email, the picture, and the QR code as a PNG for print and
slides.

To show a publication on another website, see [embedding.md](embedding.md).

## Short links

`/s/k7m2xqp` leads to a publication, an article or a page of it. What it leads to
is kept, not its address: the link goes on working when a name or the PDF changes.
When an article is deleted, it leads to the publication. It can never lead to
another site.

Short links are open to the same people as what they lead to. For others there is
nothing at that address (404), because the full address would tell the title.

`FLIPBOOK_SHORT_PREFIX` changes the `s`.

```php
use FlipbookKit\Models\ShortLink;

ShortLink::to($publication)->url();
ShortLink::to($publication, $article, page: 5)->url();   // the same link every time
```

Whoever may read a publication can ask for one:
`POST /flipbook/publications/{id}/links` with `article` (its id) and `page`, both
optional, answers `{ "url": "…" }`.
