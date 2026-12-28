# Test status

## Milestone 0: Arabic text (complete)

Run in Docker with PHP 8.3 and Poppler: `docker compose run --rm php vendor/bin/phpunit`

Tested: joined-letter repair (both kinds of PDF index, damaged and encrypted
files), reading order, columns, unreadable and empty pages, clean-up of working
files. Also run by hand on private real PDFs, which are not in this repository.

**Untested:** PDFs exported by Microsoft Word itself; selecting text in a real
browser; other PHP versions.
