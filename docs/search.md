# Search, quotes and reading as text

All three use the text that was read from the PDF when it was uploaded. Nothing has to
be installed for them: no search server, and no extension of the database.

## Search

Readers find the pages that hold all the words they enter. Pages where the words stand
together come first. The words are coloured on the pages.

- Capitals, accents and vowel marks do not matter, nor do Arabic letters that people
  write in several ways (أ إ آ ا, ة ه, ى ي) and the kind of digits.
- The last letters may be missing: "cat" also finds "catalogue".
- Arabic words are found behind joined ones: "كتاب" finds "والكتاب" and "للكتاب".
- An answer names at most 100 pages.

The database only narrows down the pages; the words are compared in PHP. That is why
SQLite, MySQL, MariaDB and PostgreSQL give the same results. A search looks at one
publication, so it stays fast without an index: 0.1 seconds for a magazine of 84 pages.

## Quotes

"Quote or copy text" in the menu of the viewer lets readers choose words on a page, with
the mouse, a finger or the arrow keys. They can copy them, or share a link. The link
opens the page with the words coloured, and other sites show the words when it is shared.

**A quote cannot be invented or changed.** The browser sends only which words were chosen,
by their numbers. The server takes the words from its own text. A quote has at most 100
words, from one page.

When the PDF is replaced, the words are looked for in the new one, on every page. A quote
that is no longer there, word for word, opens its article with a message.

## Reading as text

Readers can read an article, or a page that belongs to none, without its layout and in
larger letters. Paragraphs and headings are guessed from the places and sizes of the lines.

## PDFs without text

Scanned pages have no text, and some fonts do not say which letters they show. Such pages
are left out of all three. The page "PDF" of a publication tells its publisher how many
there are. When no page has text, readers are not offered search, quotes or text at all.

What helps: export the PDF again with its text, or run text recognition (OCR) on it before
you upload it.

## Settings

`FLIPBOOK_SHARE=false` also takes away sharing quotes; copying stays. Each reader can
search 300 times and make 60 links in a minute.
