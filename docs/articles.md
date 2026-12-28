# Articles

An article is some pages of a publication with an address of their own:
`/read/spring-issue/along-the-nile` opens the publication at that article. Its
title, short text and picture are in the page itself, where other sites look for
them when somebody shares the link.

Publishers add articles in the dashboard: open a publication, then "Articles".

| | |
|---|---|
| Title | Also makes the address. The address stays when the title changes; it can be changed by itself, and old links go on working |
| Section, author | Optional |
| First and last page | As numbered in the PDF |
| Short text | Optional, and never taken from the PDF |
| Picture | Drawn from its first page by the browser, or a picture of your own. Without one, links show the cover of the publication |

The articles are also the table of contents of the viewer. Those of one section
that follow each other stand together below its name.

## Lists on other pages

```blade
<link rel="stylesheet" href="/vendor/flipbook/highlights.css">

<x-flipbook-highlights publication="spring-issue" heading="In this issue" />
```

| Attribute | |
|---|---|
| `publication` | The name in its address, or a `Publication`. Without it, the newest articles of all publications that everybody can read |
| `section` | Only this section |
| `limit` | At most so many: 12 |
| `heading` | Shown above the list, and read out as its name |

The style sheet is optional. The list shows only what the visitor can open: for a
draft, or before its date, it is empty.
`php artisan vendor:publish --tag=flipbook-views` copies the template.

## In code

```php
$article = $publication->articles()->create([
    'title' => 'Along the Nile', 'section' => 'Travel', 'first_page' => 12, 'last_page' => 15,
]);
$article->url();         // the address for readers
$article->pictureUrl();  // null when it has none
```

## Addresses

Below `/flipbook`, for publishers, in JSON:

| Address | Purpose |
|---|---|
| `GET publications/{id}/articles.json` | All articles of a publication |
| `POST publications/{id}/articles` | A new one: `title`, `first_page`, `last_page`, `section`, `author`, `excerpt` |
| `PATCH articles/{id}` | Changes only what is given. Also `slug`, the name in the address, and `confirmed`: the article is still where it was, after the PDF was [replaced](uploads.md#replacing-a-pdf) |
| `DELETE articles/{id}` | |
| `POST articles/{id}/image` | A JPEG named `image`, up to 5 MB. Without it the picture is removed |
| `DELETE publications/{id}` | The whole publication with its files, for good |

For readers: `GET articles/{id}/image.jpg`, and `share.jpg` with 1200 x 630 pixels.

## Good to know

- Only publications that everybody can read have previews. Links to others show
  nothing of their content on other sites.
- The image for shared links needs the PHP extension `gd`. Without it the picture
  is given as it is.
