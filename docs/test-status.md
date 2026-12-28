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

**Untested:** a real shared host; PHP upload limits as the web server sees them
(the doctor reads those of the command line); a disk that is really on S3; a
queue worker killed during a job; Redis and other queues than "database" and
"sync".

All tests pass on PHP 8.3 with Laravel 13, and on PHP 8.2 and 8.3 with Laravel
12 (SQLite only). Laravel 11 is not supported: Composer refuses every release
of it because of security advisories.

Known limit: a PDF with a damaged object index is refused, even where some PDF
programs could still open it.

**Not built yet:** resumable uploads, S3 storage, the doctor's checks of range
requests and CORS, the browser's part of the no-tools fallback (the server's
part is done), the viewer and its controls, accessibility, PDF links, themes and languages.
