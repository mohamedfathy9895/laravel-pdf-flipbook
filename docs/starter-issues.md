# Tasks to begin with

Real gaps, each small enough for a first contribution. They become issues when the project
is public. [CONTRIBUTING.md](../CONTRIBUTING.md) shows how to run the tests.

## One new file

1. **A third language.** French, Spanish, Urdu, Persian or your own: see
   [extending.md](extending.md#a-language). About 300 short texts. *Done when* the pages and
   the viewer speak it, and the test of all languages passes.
2. **A sepia theme**, for long reading. Copy `packages/viewer/src/themes/light.css`. *Done
   when* it can be chosen with `theme: 'sepia'` and axe finds enough contrast in
   `test/browser/reader.spec.ts`, which already does this for light and dark.
3. **More networks for sharing**: Bluesky, Threads, Reddit, Pinterest, or a Mastodon
   instance that the reader names. `packages/viewer/src/networks`. *Done when* the address
   is in the test of all networks.

## The viewer

4. **Small pictures while dragging.** A bar below the book to slide through a long
   publication, with a small picture of the page under the finger. `sidebar.ts` already
   draws small pages. *Done when* it works with the keys as a slider, and in both directions.
5. **A sound when a page turns**, off by default. *Done when* it is silent for people who ask
   their device for less movement, and in a hidden tab.
6. **Copy a picture of the page.** An entry in the menu that copies the open page as a PNG,
   where the browser can do that. `printer.ts` shows how a page is drawn in high resolution.
7. **Notes and bookmarks of the reader**, kept in the browser only. `resume` in `reader.ts`
   shows how something is remembered.

## The Laravel package

8. **Search in the dashboard.** The list at `/flipbook` has pages but no search by title.
   `DashboardController::index()`. *Done when* it finds a title among 1,000, and only those
   that the person may change.
9. **Several publications at once**: publish, or make private, those that are ticked in the
   list.
10. **Articles from the outline of the PDF.** Many PDFs have a table of contents. Offer it as a
    list of articles that the publisher can accept. PDF.js reads the outline in the browser, as
    `sidebar.ts` does.
11. **A summary by email every week**: visits, the most read articles, new answers. The numbers
    come from `Statistics\Totals`. *Done when* nobody gets it without choosing it.
12. **A feed** (`/read/feed.xml`) of new publications and articles, beside `SitemapController`.
    *Done when* it holds only what everybody can read.
13. **A destination for answers** for a newsletter program that you use, as a class in
    `src/Leads/Destinations`: see [leads.md](leads.md#another-destination). *Done when* a test
    shows that nobody without consent is sent.

## Text of PDFs

14. **Quotes over two pages.** A quote belongs to one page today: `Models\Quote` and
    `picker.ts`. A larger task; please talk to us first.
15. **Headings and tables in "Read as text".** `Reading\Paragraphs` guesses from the size of the
    lines. Captions and tables come out badly. *Done when* a PDF made for the test reads in the
    right order.

## Next in line, and larger

**A plugin for WordPress**, the first thing on the [roadmap](../README.md#what-comes-next): a
block that shows a publication of your Laravel site by its address, first of all. The code for
[other websites](embedding.md) already does the work.
