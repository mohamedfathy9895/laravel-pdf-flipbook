# Test status

## Milestone 0: Arabic text (complete)

Run in Docker with PHP 8.3 and Poppler: `docker compose run --rm php vendor/bin/phpunit`

Tested: joined-letter repair (both kinds of PDF index, damaged and encrypted
files), reading order, columns, unreadable and empty pages, clean-up of working
files. Also run by hand on private real PDFs, which are not in this repository.

**Untested:** PDFs exported by Microsoft Word itself; selecting text in a real
browser; other PHP versions.

## Milestone 1: Core, processing and storage (in progress)

Tested with real Ghostscript: compression, page count, cover, every reason for
keeping the original (the rarer ones with a stand-in program), time limit and
unusual file names.

**Not built yet:** queued processing and cron, resumable uploads, limits,
databases, S3 storage, `flipbook:doctor`, the no-tools fallback, the viewer and
its controls, accessibility, PDF links, themes and languages.
