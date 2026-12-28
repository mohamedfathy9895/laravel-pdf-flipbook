# Test status

## Milestone 0: Arabic text (complete)

Run every PHP test in Docker, on all databases: `sh docker/test.sh`

Tested: joined-letter repair (both kinds of PDF index, damaged and encrypted
files), reading order, columns, unreadable and empty pages, clean-up of working
files. Also run by hand on private real PDFs, which are not in this repository.

**Untested:** PDFs exported by Microsoft Word itself; selecting text in a real
browser.

## Milestone 1: Core, processing and storage (in progress)

Tested with real Ghostscript: compression, page count, cover, every reason for
keeping the original (the rarer ones with a stand-in program), time limit and
unusual file names.

Tested on SQLite, MySQL 8.4, MariaDB 11.4 and PostgreSQL 17: creating and
removing the tables, storing Arabic page text and word positions, slugs,
deletion. Tested limits: size, page count, empty, fake, cut-short and protected
files, with each page-counting tool alone and with none.

All tests pass on PHP 8.3 with Laravel 13, and on PHP 8.2 and 8.3 with Laravel
12 (SQLite only). Laravel 11 is not supported: Composer refuses every release
of it because of security advisories.

Known limit: a PDF with a damaged object index is refused, even where some PDF
programs could still open it.

**Not built yet:** queued processing and cron, resumable uploads, S3 storage,
`flipbook:doctor`, the no-tools fallback, the viewer and its controls, accessibility, PDF links, themes and languages.
