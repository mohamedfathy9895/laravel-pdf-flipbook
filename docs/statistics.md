# Statistics

"Statistics" in the dashboard shows, for the last 7, 30, 90 or 365 days: visits,
readers and average time; how far a publication is read, and where readers spend
their time; articles, searches, shares, short links and the sites that readers
came from. Everything can be saved as CSV.

## What is counted

| | |
|---|---|
| Visit | Somebody had the publication open for at least three seconds, or left a page after less. After six hours a new one begins |
| Time | Seconds in which the page was in sight. It stops when the reader looks at another tab, or does nothing for five minutes |
| Page | It was in sight for at least a second |
| Article | One of its pages was in sight for five seconds |
| Reader | Browsers with the same address and name, on one day. Somebody who comes back tomorrow is counted again, and an office behind one address may be one reader |

Left out are publishers, and programs that say what they are: search engines,
previews of links, automated browsers. How many visits were left out is shown.
Programs that pretend to be people are counted.

Days begin at midnight in `app.timezone`. A visit belongs to the day on which it
began.

## Privacy

Nothing is stored in the browser for this: no cookie and no name. The server never
keeps the IP address. It tells readers apart by a code made with a secret that is
deleted a day or two later, after which nobody can find the address behind the code.
Of the site that a reader came from, only its name is kept. The words that readers
search for are kept, without who looked for them.

Whether you need to ask your readers for permission depends on your country; this is
not legal advice.

| `config/flipbook.php` | |
|---|---|
| `statistics.enabled`, or `FLIPBOOK_STATISTICS` | `false` counts nothing |
| `statistics.keep_days`, or `FLIPBOOK_STATISTICS_KEEP_DAYS` | Single visits are deleted after so many days (90). The totals of each day stay |
| `statistics.name_signed_in`, or `FLIPBOOK_NAME_SIGNED_IN` | `true` shows publishers which signed-in people read, and how much. Tell your readers |

Publishers can take a name out of the statistics on the same page. The visits are
still counted, without it.

## How it works

The reading page reports every 15 seconds what was read since the visit began, so a
report that is lost or sent twice changes nothing. `php artisan flipbook:tend` adds up
the days that are over and deletes old visits. Laravel's scheduler runs it every
minute; when it did not run for some days, the next run makes up for it.

When a reader shares something, the event `FlipbookKit\Events\ArticleShared` holds the
publication, the article (or null) and the way: `copy`, `qr`, `device` or the name of a
network. It tells that the button was pressed, not that something was sent.

With the [viewer](viewer.md) alone, `onAction` tells your page what readers do, and
`viewer.on('pages', …)` what they see.
