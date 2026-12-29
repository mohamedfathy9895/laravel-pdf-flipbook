# Who may read

A publication has a state, and may have a password as well.

| State | Who can read it |
|---|---|
| `draft` | Publishers only. Every new publication begins like this, unless the upload says otherwise |
| `scheduled` | Publishers only, until its date. Then it is `published`, to the second. Nothing has to run for that |
| `published` | Everybody |
| `private` | The people your site chooses |

To all others it does not exist: they get "not found", for the page as well as for
the PDF, the text, the cover and the image for shared links. Publishers, that is
whoever passes [`publish-flipbooks`](uploads.md#who-may-upload), can always read it.

## Private publications

Nobody but publishers can read them until your site says who may. In the `boot`
method of a service provider:

```php
use FlipbookKit\Models\Publication;
use Illuminate\Support\Facades\Gate;

Gate::define('read-private-flipbooks', function (User $user, Publication $publication) {
    return $user->is_member;
});
```

With `?User $user` the gate is also asked about people who are not signed in, for
example to let in a school by its IP address.

People who are not signed in get "not found", not your page for signing in,
because that would tell them that the publication exists. Lead your members there
yourself.

## Passwords

Whoever may read a publication is then asked for its password, once per session.
It opens this publication only. After a change the old password opens nothing any
more, not even for those who had entered it. A draft with a password stays a draft.

After 5 attempts in a minute, an IP address has to wait. Someone with many
addresses can still go on guessing, so choose a long password. Behind a proxy,
Laravel must know it ([`trustProxies`](https://laravel.com/docs/requests#configuring-trusted-proxies)),
or all readers share one address and lock each other out.

This needs the sessions of the `web` middleware, and a cache that is kept between
requests, as in every new Laravel application.

## Forms

A [form](leads.md) can ask readers who they are before they read on. It is no
protection like a password: anybody can send it.

## Changing it

Publishers find all their publications at `/flipbook`. The settings of each hold
the title, the reading direction, the state, the date and the password. Dates are
shown and entered in the time zone of the publisher's browser. The list also leads
to PDFs that failed, are still being processed, or lack their text or cover.
A publication can also be deleted there, with its PDF, [articles](articles.md), statistics
and answers from readers.

In code:

```php
$publication->publish()->save();                          // now
$publication->publish(now()->addWeek())->save();          // scheduled
$publication->update(['state' => 'private']);             // or 'draft'
$publication->protectWith('a long password')->save();     // null takes it away
```

A publication that is published again keeps its first date. `stateNow()` tells the
state, and `isPublic()` whether everybody can read it.

Or by `PATCH /flipbook/publications/{id}`, which changes only what is given:

| Field | |
|---|---|
| `title`, `direction` | |
| `slug` | The name in the address. Old links go on working |
| `state` | One of the four above |
| `published_at` | With its time zone: `2027-03-01T10:00:00+02:00`. Needed for `scheduled`, where it must be in the future. For `published` it may be in the past |
| `password` | 6 characters or more, and at most 72 bytes. Empty takes it away |

`GET /flipbook/publications/{id}` gives the same data, but never the password.

## Good to know

- Pages that not everybody can read are marked `noindex` and are not stored by the
  browser.
- With S3, readers get links that work for an hour (`FLIPBOOK_LINK_MINUTES`).
  A link that was given out before you withdraw a publication works until then.
- Whoever has read a PDF may have kept a copy.

## Event

`FlipbookKit\Events\PublicationPublished` has a `$publication`. It is sent when a
publisher publishes it or changes its date. Nothing runs when a scheduled date
arrives, so look at `$publication->published_at`, which may be in the future.
