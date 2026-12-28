# The viewer

`packages/viewer` shows a PDF in a web page: as a book whose pages turn, one page
at a time, or as one long scroll. It works without Laravel. Only the pages near
the reader are downloaded, drawn and kept in memory.

```html
<link rel="stylesheet" href="/flipbook/flipbook.css">
<div id="book" style="height: 90vh"></div>
<script type="module">
  import { open, fromServer } from '/flipbook/flipbook.mjs';

  const book = await open(document.getElementById('book'), {
    pdf: fromServer('/flipbook/versions/12/source'),   // or the address of a PDF
    direction: 'rtl',
  });
  book.on('pages', (pages) => console.log(pages));
</script>
```

The element needs a height. The folder `pdfjs` must stay beside `flipbook.mjs`,
or be given as `pdfjs`.

## Options

| Option | |
|---|---|
| `pdf` | The address of the PDF, or a function that returns `{ url, expires_in, pages }`. It is asked for a new link when the old one runs out. `pages` is a list of `[width, height]`; without it a large PDF opens later |
| `direction` | `"ltr"` (default) or `"rtl"`: Arabic books turn from left to right |
| `view` | `"book"` (default), `"single"` or `"scroll"` |
| `page` | The page to begin with, from 1 |
| `doublePages` | Pages that hold two: `"auto"` (default) splits a wide page when the other pages are half as wide, `"split"` splits all wide pages, `"keep"` none |
| `pdfjs` | The address of the folder `pdfjs` |
| `signal` | An `AbortSignal` that gives up opening |

## The open book

- `pages`, `pageCount`, `view`, `zoom` (1 to 4)
- `next()`, `previous()`, `goTo(page)`, `setView(view)`, `setZoom(zoom)`, `zoomIn()`, `zoomOut()`
- `on(event, listener)` returns a function that stops listening. Events: `pages`,
  `view`, `zoom`, `stall` (the connection was lost: `true`, or is back: `false`)
  and `error`
- `destroy()` leaves the element as it was

Pages are numbered as in the PDF. `open()` fails with an error whose `code` is
`network`, `refused`, `missing`, `changed`, `damaged` or `protected`.

## Reading

| | |
|---|---|
| Click or tap | The page on that side turns |
| Drag or swipe | The page follows |
| Double click, pinch, Ctrl and wheel | Zoom; dragging then moves the pages |
| Arrow keys, Page Up and Down, Home, End | Turn pages, when the book has the focus |
| `+`, `-`, `0`, Escape | Zoom |

People who ask their device for less movement see pages change without turning.

## Working on it

`sh docker/test-viewer.sh` checks the types and runs all tests in Node, Chromium,
Firefox and WebKit. `npm run build` in `packages/viewer` makes `dist/`.
