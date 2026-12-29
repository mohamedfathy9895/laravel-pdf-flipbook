# flipbook-kit

Reads a PDF in a web page: as a book whose pages turn, page by page, or as one long scroll.
Left to right and right to left. With search, quotes, printing, sharing, and everything that
keyboards and screen readers need. No framework.

```js
import { read } from 'flipbook-kit';
import 'flipbook-kit/flipbook.css';

const reader = read(document.getElementById('book'), {
  pdf: '/spring-issue.pdf',
  title: 'Spring issue',
  pdfjs: '/flipbook/pdfjs/',
});
const book = await reader.ready;
book.on('pages', (pages) => console.log(pages));
```

The element needs a height. PDF.js is loaded only when a book is opened, from the folder
`dist/pdfjs` of this package: copy it to your site and name its address with `pdfjs`.
Without a bundler, put the whole folder `dist` on your site and leave `pdfjs` out.

All options, the open book and its events are in `docs/viewer.md` of the repository, where
you also find a Laravel package with uploads, articles, statistics and forms.

MIT. `NOTICES.md` in `dist` names the work of others that it contains.
