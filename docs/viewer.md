# The viewer

`packages/viewer` shows a PDF in a web page: as a book whose pages turn, one page
at a time, or as one long scroll. It works without Laravel; for the page that the
Laravel package makes with it, see [reading.md](reading.md). Only the pages near
the reader are downloaded, drawn and kept in memory.

```html
<link rel="stylesheet" href="/flipbook/flipbook.css">
<div id="book" style="height: 90vh"></div>
<script type="module">
  import { read, fromServer } from '/flipbook/flipbook.js';

  const reader = read(document.getElementById('book'), {
    pdf: fromServer('/flipbook/versions/12/source'),   // or the address of a PDF
    title: 'Spring issue',
    direction: 'rtl',
  });
  const book = await reader.ready;
  book.on('pages', (pages) => console.log(pages));
</script>
```

`read()` shows the book with a bar of controls, messages and everything that
screen readers need. `open()` shows the pages alone, for sites that make their
own controls; it takes the options under "Options" and returns the open book.

With a bundler, `npm install pdf-flipbook-viewer` and import from `pdf-flipbook-viewer`
and `pdf-flipbook-viewer/flipbook.css`. TypeScript knows the types.

The element needs a height. The folder `pdfjs` must stay beside `flipbook.js`,
or be given as `pdfjs`.

All places are shares of the page, 0 to 1, from its top left corner.

`ask()` shows a form in the place of the book: see [Asking readers](#asking-readers).

`qrPicture(text)` gives a QR code as an SVG element, and `saveQr(text, name)`
saves it as a PNG.

`openPdf()` opens a PDF without showing it, and downloads only what is asked for.

## Options of `read()`

All of those under "Options", and:

| Option | |
|---|---|
| `title` | Of the document, for screen readers |
| `language` | Of the buttons and messages: `"en"` or `"ar"`. By default the `lang` of the site |
| `strings` | Replaces some of the texts: see `src/locales/en.ts` |
| `theme` | `"auto"` (default) follows the device, `"light"`, `"dark"`, or your own |
| `brand` | `{ name, logo, href, newWindow }`: your name, or an image in its place, at the beginning of the bar |
| `bar` | `false` leaves out the bar with the controls. The mouse, fingers and keys still work |
| `sidebar` | `false` leaves out the contents and the small pictures of the pages |
| `contents` | A table of contents, `[{ title, page, items }]`. By default the one in the PDF |
| `text` | A function that gives the text of a page to screen readers. By default it is read from the PDF |
| `search` | `false` leaves out searching. By default it looks through the text in the PDF. Or a function for a server that knows the text, `async (query, signal) => ({ total, results: [{ page, snippet: [[text, found]], marks: [[x, y, width, height]] }] })` |
| `words` | `false` leaves out choosing words. By default they come from the PDF. Or `async (page) => lines`, where a line is a list of `[text, x, y, width, height]` in the order of reading |
| `quote` | Makes a link to chosen words: `async ({ page, first, last }) => ({ text, url, short })`, with the numbers of the first and last word on the page. Without it they can only be copied |
| `passage` | Gives the article to which a page belongs as text, `async (page) => ({ title, author, pages: [{ page, parts: [["heading" or "text", words]] }] })`; `parts` is `null` when a page has no text. Without it "Read as text" is not offered |
| `marks` | Places that are coloured from the beginning, `[{ page, x, y, width, height }]` |
| `notice` | A message at the beginning |
| `resume` | A name for the document. The browser then remembers the last page under it, and offers to go there |
| `form` | Questions to the reader: see [Asking readers](#asking-readers) |
| `onAction` | `(kind, name) => …` is told what the reader does: `search` with the words, `share` with the way, `quote`, `download`, `print` |
| `print` | `false` leaves out printing |
| `share` | `false` leaves out sharing, or `{ url, text, at, short, networks }`, all optional: the link; what is sent with it; a function that adds a page to it, `(url, page) => string`; a function that asks your server for a short link, `async (page) => string`, where `page` is `null` for the whole document; and which networks to offer, such as `["whatsapp", "email"]` |
| `download` | `false` leaves out the download, or another address to download from |

**Leaving out "Download" does not protect a PDF.** Whoever can read it can also
save it.

`reader.ready` waits until the book is open. When it does not open, the reader is
told why and can try again. `reader.destroy()` leaves the element as it was.

## Options

| Option | |
|---|---|
| `pdf` | The address of the PDF, or a function that returns `{ url, expires_in, pages }`. It is asked for a new link when the old one runs out. `pages` is a list of `[width, height]`; without it a large PDF opens later |
| `direction` | `"ltr"` (default) or `"rtl"`: Arabic books turn from left to right |
| `view` | `"book"` (default), `"single"` or `"scroll"` |
| `page` | The page to begin with, from 1 |
| `doublePages` | Pages that hold two: `"auto"` (default) splits a wide page when the other pages are half as wide, `"split"` splits all wide pages, `"keep"` none |
| `pdfjs` | The address of the folder `pdfjs` |
| `videos` | Videos on the pages, `[{ page, x, y, width, height, title }]` with one of `youtube` (its code), `vimeo` (its number) and `src` (the address of a file). Places are shares of the page from its top left corner, 0 to 1. Nothing is loaded before the button is pressed |
| `words` | For `open()` only: what is said about links and videos, `{ linkInside, newWindow, playVideo, close }` |
| `signal` | An `AbortSignal` that gives up opening |

## The open book

- `pages`, `pageCount`, `view`, `zoom` (1 to 4)
- `next()`, `previous()`, `goTo(page)`, `setView(view)`, `setZoom(zoom)`, `zoomIn()`, `zoomOut()`
- `highlight(marks)` colours places on the pages, and `reveal(mark)` turns to one
- `pick(onChoice)` lets the reader choose words until the function that it returns
  is called; `onChoice` gets `{ page, first, last, text, marks }`, or `null`
- `on(event, listener)` returns a function that stops listening. Events: `pages`,
  `view`, `zoom`, `stall` (the connection was lost: `true`, or is back: `false`),
  `beyond` (the reader wants to go on after the last page, to this one) and `error`
- `key(event)` does what a key stands for, for keys that are pressed on your own
  controls
- `text(page)`, `lines(page)`, `ratio(page)` and `document`, the PDF as opened by PDF.js
- `destroy()` leaves the element as it was

Pages are numbered as in the PDF. `open()` fails with an error whose `code` is
`network`, `refused`, `missing`, `changed`, `damaged` or `protected`.

## Asking readers

```js
read(root, {
  pdf: '/first-pages.pdf',
  form: {
    when: 'page',          // or 'open': before the first page, or 'download'
    page: 3,               // with 'page': after this one
    required: true,        // false adds "Not now"
    title: 'Read on',
    text: 'Tell us who you are.',
    button: 'Read on',
    fields: [
      { name: 'email', label: 'Email address', type: 'email', required: true, autocomplete: 'email' },
      { name: 'news', label: 'Send me the newsletter', type: 'checkbox' },
    ],
    privacy: { label: 'How your data is used', href: '/privacy' },
    send: async (values) => { /* { email: '…', news: false } */ },
    onSkip: () => {},
  },
});
```

`type` is `text`, `email`, `tel` or `checkbox`. When `send` fails, the reader can try
again; an error with `fields: { email: ['…'] }` is shown beside that question.

**A form in the browser protects nothing: whoever has the PDF has all of it.** To keep
pages to yourself, give out a PDF without them, as above, and open another one in
`send`. When there is nothing to show before the form,
`ask(root, { form, title, cover, language, theme })` shows it alone, beside a picture;
the function that it returns takes it away. The [Laravel package](leads.md) does both.

A hidden field `more_about_you` is sent only when a program filled it in.

## Reading

| | |
|---|---|
| Click or tap | The page on that side turns |
| Drag or swipe | The page follows |
| Double click, pinch, Ctrl and wheel | Zoom; dragging then moves the pages |
| Arrow keys, Page Up and Down, Home, End | Turn pages, when the book has the focus |
| Space, Page Up and Down, up and down arrows | Scroll, when all pages are below each other |
| `+`, `-`, `0`, Escape | Zoom |

People who ask their device for less movement see pages change without turning.

## Links in the PDF

Links to other pages turn the pages. Links to sites open a new window. Only
`http`, `https`, `mailto` and `tel` are followed; scripts, files and programs
that a PDF names are ignored.

## Languages and themes

A language is one file in `src/locales`: copy `en.ts` and list it in `index.ts`.
A network for sharing is one file in `src/networks`.
A theme is one file in `src/themes`: copy `light.css` and list it in `reader.css`.
A site can also set the same variables in its own styles:

```css
.fbk-reader[data-theme="sepia"] { --fbk-desk: #e4d8bf; --fbk-accent: #8a4b08; }
```

Variables that are not set keep the values of the light theme. Letters need a
contrast of at least 4.5 to 1.

## Content policy

The viewer works with a strict `Content-Security-Policy`. It needs
`script-src 'self' 'wasm-unsafe-eval'`, `style-src 'self'`, `worker-src 'self'`,
`font-src 'self' data:`, `img-src 'self' blob:`, and in `connect-src` the
address of the storage. For videos also `frame-src https://www.youtube-nocookie.com
https://player.vimeo.com`, and `media-src` for files.

## Printing

The chosen pages are drawn at 150 dots per inch and then handed to the browser.
A long book takes a while, and can be cancelled.

## Working on it

`sh docker/test-viewer.sh` checks the types and runs all tests in Node, Chromium,
Firefox and WebKit. `npm run build` in `packages/viewer` makes `dist/`.

The Laravel package has its own copy in `resources/dist`, because Composer builds
nothing. After a change run `sh docker/build-viewer.sh` and commit that folder
too; the tests fail when it is old. `sh docker/test-site.sh` runs the pages of the
Laravel package in the three browsers, with real sites and S3 storage.
