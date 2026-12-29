# PDF Flipbook Viewer

Shows a PDF in a web page as a flipbook: as a book whose pages turn, page by page, or as one long scroll.
Left to right and right to left. With search, quotes, printing, sharing, and everything that
keyboards and screen readers need. No framework.

**[Try it: two sample magazines](https://mohamedfathy9895.github.io/laravel-pdf-flipbook/)**

```
npm install pdf-flipbook-viewer
```

```js
import { read } from 'pdf-flipbook-viewer';
import 'pdf-flipbook-viewer/flipbook.css';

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

All options, the open book and its events are in [the documentation](https://github.com/mohamedfathy9895/laravel-pdf-flipbook/blob/main/docs/viewer.md).
The same project has a [Laravel package](https://github.com/mohamedfathy9895/laravel-pdf-flipbook) with uploads, articles, statistics and forms.

MIT. `NOTICES.md` in `dist` names the work of others that it contains.
