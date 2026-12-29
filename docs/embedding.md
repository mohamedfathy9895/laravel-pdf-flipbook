# Showing a publication on another website

"Share" in the dashboard has a part "Show it on a website" for the publication and
for each article, with three codes to paste.

**In the page.** An `<iframe>`, which needs no script and works in nearly every
website builder:

```html
<iframe src="https://www.example.com/read/spring-issue?embed=1" title="Spring issue"
        width="960" height="640" style="border:0;max-width:100%" loading="lazy"
        allow="fullscreen; clipboard-write; web-share"></iframe>
```

**A link, or the cover, that opens it over the page:**

```html
<a href="https://www.example.com/read/spring-issue" data-flipbook-publication data-flipbook-mode="popup">Read it</a>
<script src="https://www.example.com/vendor/flipbook/embed.js" async></script>
```

Without the script the link leads to the publication. With an image inside, it is a
cover to press. Escape or the button closes the book, and the link has the focus again.

## Choices

On any element. The script is needed once in a page.

| With the script | In an address | |
|---|---|---|
| `data-flipbook-publication` | | The address of a publication or article. Empty means the `href` |
| `data-flipbook-mode` | | `inline` (default) puts it in the place of the element, `popup` opens it over the page |
| `data-flipbook-page="5"` | `page=5` | The page to begin with |
| `data-flipbook-theme="dark"` | `theme=dark` | `auto`, `light`, `dark`, or [your own](viewer.md#languages-and-themes) |
| `data-flipbook-hide="share,print"` | `hide=share,print` | Leaves out `bar` (all controls), `sidebar`, `search`, `share`, `print`, `download`, `brand` |
| `data-flipbook-language="ar"` | `lang=ar` | Of the buttons. With the script, the `lang` of the page is used by default |
| `data-flipbook-height="600"` | | In pixels, with `inline`. By default it follows the width |
| `data-flipbook-title` | | For people who use a screen reader. By default the text of the element |

An address also needs `embed=1`; without it the others change nothing. **Leaving out
"Download" does not protect a PDF.**

## Which websites may show it

All of them, until you name some:

```
FLIPBOOK_EMBED_DOMAINS="example.com, *.example.org"
```

`*.example.org` stands for `www.example.org` and all others below it, but not for
`example.org` itself. An empty value allows your own site only. Browsers keep to this
(`frame-ancestors`), for the normal address of a publication as well.

Two things can stand in the way:

- **A content policy of your own.** When your site sends a `Content-Security-Policy`,
  add to it instead of replacing it: `$response->headers->set('Content-Security-Policy', $policy, false)`.
- **A website with a content policy.** It has to allow yours in `frame-src`, and in
  `script-src` for the script. Nothing else is needed.

`X-Frame-Options: SAMEORIGIN` from your web server does no harm to publications, as
browsers follow the newer rule. The dashboard can never be shown in other websites.

## What readers can do there

The same as on your site. Reading, searching, sharing and [forms](leads.md) work when
the browser keeps no cookies of embedded pages. Shared links lead to your site.

- A **password** is asked for on your site, in a new window.
- **Private** publications stay closed to people whom only a sign-in would let in,
  because browsers do not send it along. Drafts are closed to everybody but publishers.
- [Statistics](statistics.md) count these readers too, and name the website.

## Talking to it

With the script, the element tells what happens in the book:

```js
const book = document.querySelector('[data-flipbook-publication]');
book.addEventListener('flipbook:pages', ({ detail }) => console.log(detail.pages));
book.flipbook.goTo(12);
```

An `inline` link becomes a `<div>` with the same attributes, so look for it after the
script ran, or listen on `document`: the events bubble.

| Event | `detail` |
|---|---|
| `flipbook:ready` | `{ pageCount, pages }`. Again when a form gave access to all pages |
| `flipbook:pages` | `{ pages }`, the pages in sight |
| `flipbook:action` | `{ kind }`: `search`, `share`, `quote`, `download` or `print` |
| `flipbook:form` | `{}`. The form was sent; its answers stay with you |
| `flipbook:close` | The popup was closed |

`element.flipbook` has `goTo(page)`, `next()`, `previous()`, `open()` and `close()`.
Call `flipbookKit.start()` after adding more elements to the page.

Without the script, add `origin=https://www.your-website.com` to the address. The same
events then arrive as messages (`{ type: 'flipbook:pages', pages: [4, 5] }`), and
`{ type: 'flipbook:goTo', page: 12 }`, `flipbook:next` and `flipbook:previous` are
understood. Compare `event.origin` before you trust a message.

## oEmbed

Programs that know [oEmbed](https://oembed.com) turn a link into the book by
themselves. The page names its address, and `/read/oembed.json?url=…` answers for
publications and articles that everybody can read, also by short link. For all others it
says "not found". `maxwidth` and `maxheight` are kept.

WordPress shows books of sites it does not know only without scripts, where they cannot
work. Use the `<iframe>` in a "Custom HTML" block there.
