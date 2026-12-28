# Videos on the pages

A video lies on a page as a button, at the place that the publisher chose. It
plays over the publication. Nothing is loaded from YouTube, Vimeo or your storage
before a reader presses the button, so those sites learn nothing of the others.

Publishers add videos in the dashboard: open a publication, then "Videos". The
place is drawn on the page with the mouse or a finger, or entered in percent.

| | |
|---|---|
| YouTube | Played from `youtube-nocookie.com` |
| Vimeo | Played with "do not track". The address of a video that is not listed works too |
| A file | MP4 or WebM, up to 500 MB (`FLIPBOOK_MAX_VIDEO_MEGABYTES`). It is uploaded in parts like a PDF, and kept with the other files, so the same people can open it as the publication. It is not converted: choose a format that browsers play, such as H.264 in MP4 |

When the PDF is [replaced](uploads.md#replacing-a-pdf), the new one begins with the
videos of the old one, on the same page numbers and places. **Look at them once:** they
are not moved when the pages are. An older PDF that is put online again brings its own.

## Content policy

With a `Content-Security-Policy`, allow what you use:

```
frame-src https://www.youtube-nocookie.com https://player.vimeo.com;
media-src 'self' https://your-storage.example.com
```

## Addresses

Below `/flipbook`, for publishers, in JSON:

| Address | Purpose |
|---|---|
| `POST publications/{id}/videos` | A new one: `page`, `title`, `x`, `y`, `width`, `height` (shares of the page from its top left corner, 0 to 1) and `address`. Without `address` it waits for a file |
| `PATCH videos/{id}` | Changes only what is given |
| `DELETE videos/{id}` | With its file |

A file is sent with the same client as a PDF:
`upload(file, { video: id })`, see [uploads.md](uploads.md).
For readers: `GET videos/{id}/file`, in ranges.
