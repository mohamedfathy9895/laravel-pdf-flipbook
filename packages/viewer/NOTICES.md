# Work of others in this folder

pdf-flipbook-viewer is under the MIT licence. Its built files contain or come with:

| | Licence | Where |
|---|---|---|
| [page-flip](https://github.com/Nodlik/StPageFlip) 2.0.7, turns the pages | MIT, below | inside `flipbook.js` |
| [uqr](https://github.com/unjs/uqr) 0.1.3, draws QR codes, after [Project Nayuki](https://www.nayuki.io/page/qr-code-generator-library) | MIT, below | inside `flipbook.js` |
| [PDF.js](https://github.com/mozilla/pdf.js) 6.5.438, reads PDFs | Apache 2.0 | `pdfjs/`, with its text in `pdfjs/LICENSE` |
| Character maps of Adobe | BSD, 3 clauses | `pdfjs/cmaps/`, with `LICENSE` |
| Colour profiles | CC0 | `pdfjs/iccs/`, with `LICENSE` |
| Foxit and Liberation fonts | BSD, 3 clauses, and GPL 2 with an exception for fonts | `pdfjs/standard_fonts/`, with `LICENSE_FOXIT` and `LICENSE_LIBERATION` |
| Decoders for images and colours (OpenJPEG, JBIG2 of PDFium, qcms), and QuickJS | BSD, 2 and 3 clauses, and MIT | `pdfjs/wasm/`, with a `LICENSE_…` for each |

`pdfjs/` holds the files of PDF.js as Mozilla publishes them. Only the endings of two
names were changed, from `.mjs` to `.js`. From page-flip, the styles that it writes into
the page were left out.

## page-flip

MIT License

Copyright (c) 2020 Nodlik

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

## uqr

MIT License

Copyright (c) Project Nayuki
Copyright (c) 2023 Anthony Fu <https://github.com/antfu>

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
