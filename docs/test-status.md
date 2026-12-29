# Test status

## Arabic text

Run every PHP test in Docker, on all databases: `sh docker/test.sh`

Tested: joined-letter repair (both kinds of PDF index, damaged and encrypted
files), reading order, columns, unreadable and empty pages, clean-up of working
files. Also run by hand on private real PDFs, which are not in this repository.

**Untested:** PDFs exported by Microsoft Word itself; selecting text in a real
browser.

## Core, processing and storage

Tested with real Ghostscript: compression, page count, cover, every reason for
keeping the original (the rarer ones with a stand-in program), time limit and
unusual file names.

Tested on SQLite, MySQL 8.4, MariaDB 11.4 and PostgreSQL 17: creating and
removing the tables, storing Arabic page text and word positions, slugs,
deletion. Tested limits: size, page count, empty, fake, cut-short and protected
files, with each page-counting tool alone and with none.

Tested processing, on all four databases: from upload to ready by cron alone,
one step per run; on a local disk and on one without local paths; a failure at
every step, then a retry or going on without it; crashes, lost claims, deletion
during a step, overlapping runs, late older versions; jobs on a queue; messages
in English and Arabic; `flipbook:doctor` passing and failing. Also without any
program, on a PHP where proc_open is disabled, with the page count, text and
cover given as a browser would send them.

Run by hand in a new Laravel application: the real scheduler; a real queue
worker (MariaDB); a killed run; four processes sharing 12 PDFs on MySQL and on
PostgreSQL, where each of the 60 steps ran exactly once; six private real PDFs.

Tested uploads, on all four databases: parts in any order, going on after a
reload, limits before and during, damaged parts and files, somebody else's
upload, people without the right, repeated and simultaneous requests, disk
errors, cancelling, clean-up. Also with the real JavaScript client (in Node) and
a real PHP server that accepts 2 MB per request: a server killed in the middle,
lost answers, damaged parts, a proxy with a lower limit, protection against
forged requests, then processing by the cron command alone.

Tested reading: ranges on local files, on a disk without links, and on S3 (with
VersityGW, a compatible server); signed links that run out, and new ones; the
CORS rules in `storage.md`; who may read; files removed with their publication.
`flipbook:doctor` finds missing ranges, low limits of the web server and missing
CORS rules.

Tested the viewer (`sh docker/test-viewer.sh`), in Chromium, Firefox and WebKit,
by looking at what is really on the screen: turning pages from left to right and
from right to left, also halfway through a turn; double pages; one page at a
time; scrolling; resizing; zoom by mouse, wheel and keys; the arrow keys;
downloading and drawing only what is near; links that run out and lost
connections, with a small stand-in for S3; several books on a page; closing a
book without a trace. On phone screens, in Chromium and WebKit: taps and double
taps. Swipes, pinches and scrolling past the book with real touches: in Chromium
only. Looked at by hand with private real PDFs of up to 112 pages.

Tested the controls around it in the same three browsers: turning pages, going to
a page (also with Arabic digits), zoom, views, small pages, table of contents,
full screen and its replacement, printing (up to the call to the printer),
download, messages and trying again; use with the keyboard alone, visible focus,
announcements and page text; links to pages and sites in both directions of
reading, on double pages and while zoomed, with unsafe ones left out; English and
Arabic; light and dark; a strict content policy; a phone 320 pixels wide. axe
finds no errors against WCAG 2.2 AA in either theme or language.

Tested the pages of the Laravel package (`sh docker/test-site.sh`) in Chromium,
Firefox and WebKit, against three running sites: files on the site itself, on S3
(VersityGW, another origin, links that work for three seconds), and a server
without Ghostscript and Poppler. A PDF is chosen in the form, uploaded in parts,
processed by the cron command, read, and saved again without a changed byte.
Also: going on after a lost connection and after a reload; refusals; a failed
step; text, page count and cover made in the browser, also after an interruption;
English and Arabic; 320 pixels wide; a strict content policy; axe without errors.
Compared by hand on six private real PDFs of up to 112 pages: the text made in the
browser holds 69 to 100% of the words that the server reads. One of them has fonts
that neither can read.

**Untested:** the viewer with a real screen reader and with people who depend on one
(automatic checks find only part of the problems); printing on paper, and printing
on phones; the viewer on a real iPhone or Android phone, and in Safari itself
(Playwright's WebKit is not the same); swipes and pinches in WebKit;
a real shared host; Amazon S3 itself and other commercial storage; nginx, Apache
and PHP-FPM (only PHP's own server was used); uploads of hundreds of megabytes; a
queue worker killed during a job; Redis and other queues than "database" and
"sync".

All tests pass on PHP 8.3 with Laravel 13, and on PHP 8.2 and 8.3 with Laravel
12 (SQLite only). Laravel 11 is not supported: Composer refuses every release
of it because of security advisories.

Known limit: a PDF with a damaged object index is refused, even where some PDF
programs could still open it.

Known limit: in the scrolling view of a PDF without links, axe reports
"scrollable-region-focusable". The keyboard does scroll there, because the book
around the area takes the focus; this is tested.

Known limit: vertical text, as in some Japanese books, gets imprecise places when
the browser reads it.

## Publications, articles and sharing

Tested who may read, on all four databases: each state, with and without a
password, for guests, signed-in people, members and publishers, on every route
that gives readers something. A test fails when a new route is not in that list.
Also: the second at which a schedule begins, with other time zones for the server
and the publisher; right, wrong and changed passwords; the limit on guessing;
settings that make no sense. In Chromium, Firefox and WebKit, with local files and
with S3: a password entered by keyboard and mouse, then the withdrawal of the
publication; axe without errors.

Tested the pages for publishers, on all four databases: the list, also when the site
decides for each publication who may change it, over several pages, and with work
that failed or was cut off. In the three browsers: a draft that gets a title, a
date, a password and is published, by a publisher in another time zone than the
server; mistakes and a lost sign-in; English and Arabic; 320 pixels wide; axe
without errors.

Tested articles, on all four databases: making, changing and deleting them; previews
in the page itself, without scripts; pictures; the list for other pages, which shows
only what the visitor can open; every state on the routes of articles. In the three
browsers, also with a server that has no programs: a picture drawn from a page and
one of the publisher's own; an article opened from another page of the site; the
address while turning pages; deleting a publication; axe without errors.

Tested addresses, on all four databases: names changed several times and back again,
which leads to the newest in one step; names that belong to something else; that an
old address tells nothing to people who may not read; the sitemap, canonical
addresses and structured data, for every state.

Tested the replacement of a PDF, on all four databases: a new one that is ready, one
that fails, one with too many pages that only the browser could count; articles that
stayed, moved or are gone; going back and forth; deleting an old one. In the three
browsers: the same by a publisher, while somebody else has the old one open.

Tested sharing, on all four databases: one short link for each place; other names, a
deleted article, codes that are taken; links that would lead elsewhere; every state.
In the three browsers: QR codes read back by a decoder (also with Arabic and very long
links); the address given to each network; copying, also where the browser refuses; a
page shared by one reader and opened by another; what publishers save and send.

Tested videos, on all four databases: every form of address; places beyond the page;
files in parts, their type, size and ranges; copies for a new PDF; files removed when
nothing plays them; every state. In the three browsers: places in both directions of
reading, zoomed and in every view; a place drawn with the mouse; the keyboard; nothing
loaded before the button is pressed; a film recorded by the browser, uploaded and played
from the site and from S3 (Chromium and Firefox, as WebKit records no WebM here).

**Untested:** the real players of YouTube and Vimeo, which the tests replace with a page
of their own; MP4 films; places drawn with a finger; whether each network still accepts its address, as they are never
called by the tests; QR codes scanned from paper; the list of programs of a phone;
the list with thousands of publications of which a person may change
only a few; the limit on guessing behind a real proxy, and with Redis or
Memcached as the cache.

## Search and quotes

Tested the server, with the same cases on all four databases: capitals, accents, vowel
marks, letters and digits that are written in several ways, joined prefixes, words
over two lines, languages without spaces, signs that mean something to a database;
pages that cannot be trusted and other publications; quotes that name words which do
not exist, or bring their own text; quotes after a new PDF, after going back, after
the old PDF or the article was deleted; articles as text; every state on every route.

Tested in Chromium, Firefox and WebKit: coloured places in both directions of reading,
zoomed, in every view and on halves of double pages; searching without a server; slow
and failed answers; words chosen with the mouse, the keys and while zoomed, copied and
shared; reading as text; going on where one stopped; English, Arabic and 320 pixels
wide; axe without errors. Also through the Laravel package, on its three sites.

By hand on six private real PDFs: 72 of 72 quotes that were chosen with the mouse were
the right words, and a search in 84 pages took 0.1 seconds.

**Untested:** words chosen with a finger on a real phone; publications with thousands of
pages; how well articles with unusual layouts, such as tables and captions, read as text.

Known limits: a search looks for the beginning of words, not for other forms of them
(plurals, irregular verbs); a quote belongs to one page.

## Statistics, leads and gating

Tested statistics, on all four databases: reports that are repeated, late, wrong or
too long; totals that are the same before and after a day is added up, after runs that
were missed or repeated, and after the visits were deleted; midnight in another time
zone and days on which the clock changes; articles that moved to other pages with a new
PDF; programs and publishers left out; names shown only when the site wants it, and
taken away again; spreadsheets with formulas written by readers. In the three browsers:
a real visit with a hidden tab and a search, up to the last report while the page
closes; the page for publishers with mouse and keyboard, in Arabic, dark and 320 pixels
wide; axe without errors.

Tested forms, on all four databases: every route that gives something of a publication
(PDF, text, search, words, quotes, articles, pictures, videos), for readers who have
sent the form and who have not; a test that fails when a check is taken out; passes that
are forged, too old or of another publication; answers that are wrong or come from
programs; deliveries that fail, are repeated or are no longer wanted; webhooks that lead
into the network of the server; signatures; deleting a person. With Ghostscript: nothing
of the closed pages is in the PDF with the first ones, not even in outlines, attachments
or unused objects. In the three browsers: the form before the first page, after some and
before the download, with keyboard and mouse and in every view; reading on without a
reload, with local files, with S3, on a server without programs, and in a browser that
keeps no cookies; Arabic, 320 pixels wide; axe without errors.

**Untested:** publications with hundreds of thousands of visits a day; how many programs
that pretend to be people are counted; emails and webhooks to real services, as the tests
answer in their place.

## Embedding

Tested the server, on all four databases: which websites are named to the browser, and
values that would break that rule; choices that make no sense; oEmbed for every state, old
addresses, short links and sizes; that publishers' pages are never framed.

Tested in Chromium, Firefox and WebKit, from websites with another address and a strict
content policy: in the page, as a popup and with the cover, with the codes that
publishers copy; messages in both directions, and none from elsewhere; the keyboard into
the popup and back; websites that are named and one that is not; English and Arabic; a
form, reading and a short link in a browser that keeps no cookies; axe without errors.

**Untested:** real website builders and WordPress; private publications for people who are
signed in, which depends on the cookies of the site.

## Documentation and first release

Tested: that every link in the documentation leads to a file and a heading, and that every
setting, event and address of the code is described, as part of the PHP tests. The files for
GitHub with actionlint. The whole history and all files with Gitleaks. What Composer and npm
would install.

The npm package, packed and installed in an empty project: its types with and without
`skipLibCheck`, and a build with esbuild. The same again with version 0.1.0 installed from npm.

By hand, in Chromium, Firefox and WebKit: the README, step by step, in a new Laravel 12 site
with the Livewire starter kit and only what Composer installs. Signing in, uploading a
magazine, waiting for cron, an article, its short link, search, a quote, a form with free
pages, statistics, another PDF with one more page, and the old links after that. The same
again with version 0.1.0 installed from Packagist.

On GitHub: all tests, with PHP 8.2, 8.3 and 8.4.

**Untested:** secret scanning on GitHub itself; the previews that WhatsApp, Facebook and
others make of a real public address; real phones and tablets; screen readers used by a
person; Inertia starter kits, for which only the answer of the server was tested; paid
storage and CDNs, as all tests use a program that works like S3.
