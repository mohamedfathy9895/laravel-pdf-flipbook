# How text is read from PDFs

Decided in December 2026, after comparing PDF.js 6.5, Ghostscript 10.02 and
Poppler 24.02 on Arabic PDFs.

## Decision

- **Text and positions** come from Poppler (`pdftotext -bbox`), after a repair
  of joined letters, with our own reading order.
- **Text is read from the uploaded original, before compression.** Ghostscript
  rewrites fonts: on a real 84-page magazine, the text read from the compressed
  copy differed on every page.
- **Quotes** are shared by position. The browser sends the page and the area
  selected; the server takes the words from its own stored text. Quote text
  sent by a browser is never trusted.
- **Pages with unreadable fonts** are detected. The publisher is warned, and
  search and quotes are off for those pages.

## Results

Lines read without any wrong letter, ignoring diacritics, spaces and
punctuation. The expected text was typed from the printed pages. For the
generated samples it was also checked against the text they were made from.

| Test PDF | Lines | Poppler | Poppler with repair |
|---|---|---|---|
| Magazine, current InDesign | 25 | 2 | 25 |
| Magazine, InDesign CS3 (2008) | 18 | 13 | 18 |
| One page, Microsoft Print to PDF | 9 | 9 | 9 |
| Generated samples (browser, LibreOffice, ReportLab) | 36 | 35 | 36 |

On the generated samples alone, PDF.js read 12 of 36 lines correctly, and
Ghostscript 24 of 36 after its reversed text was put in order.

All 163 passages of the generated samples are read correctly with the repair.

Matching quotes by text failed: comparing normalised text accepted 12 of 36
genuine selections, and allowing 10% differences accepted 51 of 73 altered
quotes. Matching by position accepted 35 of 36 genuine selections, measured
before the repair covered letters stated on the page.

## Why a repair is needed

Arabic fonts draw pairs such as lam + meem as one shape. The PDF maps that shape
to its letters correctly, but Poppler reverses all letters of a right-to-left
line, including those inside one shape. `LigatureRepair` reverses them in a
temporary copy beforehand. The original PDF is never changed. It covers the
font's letter map and letters stated on the page (`/ActualText`, used by Chrome).

## Known limits

- Some older PDFs hold characters with no known letter. A page where they exceed
  1% is treated as unreadable. That threshold is provisional.
- Scanned pages have no text. Text recognition (OCR) is not included.
- A table is read column by column.
- Letters stated inside reusable drawings (form XObjects) are not repaired.
- Encrypted PDFs are refused by the repair.
- Not yet tested: PDFs exported by Microsoft Word itself.
