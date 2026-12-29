# Asking readers

Under "Form" in the dashboard, a publication can ask its readers for their email
address and, if you like, their name, company, phone, an answer to a question of
your own, and a consent. It asks before the first page, after some pages, or before
the PDF is downloaded.

To see the form yourself, open the publication in a private window: publishers are
never asked.

## What is kept from readers

With "Reading goes on only after it", the server keeps the pages to itself until the
form was sent:

| When | What everybody gets |
|---|---|
| Before the first page | No part of the PDF |
| After some pages | A PDF that holds those pages and nothing else |
| Before the download | The whole PDF. The browser needs it to show the pages, so whoever knows how can save it without the form |

The same goes for the text, the search, quotes, videos and articles behind those
pages. **Some things stay public**, because they invite people to read: the cover, the
title and the number of pages, the titles and summaries of articles, and pictures that
you chose for them. A picture that was drawn from a closed page is not shown.

Taking some pages out of a PDF needs [Ghostscript](processing.md). Without it, and for
the minute until they are made, the form comes before the first page.

Without that box, readers can say "Not now" and are not asked again for a week.
Nothing is kept from them.

The server does not check that an email address belongs to the reader. Whoever sent the
form can read for 30 days in that browser. A [password or a private
publication](access.md) protects better than a form.

## Where answers go

They are listed under the form, can be saved as CSV, and can be sent on:

- **By email**, with the mail settings of your site (`MAIL_…`).
- **To a webhook**, an address of another program, as JSON:

```json
{
  "id": 17,
  "type": "lead.captured",
  "created_at": "2027-03-01T08:00:00Z",
  "publication": { "id": 3, "title": "Spring issue", "url": "https://www.example.com/read/spring-issue" },
  "article": null,
  "lead": {
    "id": 9, "email": "mona@example.com", "name": "Mona", "company": null, "phone": null,
    "question": null, "answer": null, "consent": "Send me the newsletter",
    "page": 4, "language": "en", "named_in_statistics": false
  }
}
```

`flipbook:tend` sends them; Laravel's scheduler runs it every minute. When an answer
does not arrive, it is tried again after 1, 5 and 30 minutes, 2, 6 and 24 hours. Then
the page says so, and has a button to begin again.

The same answer can arrive twice, so look at `id`. Everything but a status from 200 to
299 counts as not arrived, redirects too.

### Checking the signature

The key is on the page with the form, after an address was saved. `X-Flipbook-Signature`
is `t=<time>,v1=<signature>`:

```php
preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $request->header('X-Flipbook-Signature', ''), $m);
$right = hash_hmac('sha256', ($m[1] ?? '').'.'.$request->getContent(), $key);
abort_unless(hash_equals($right, $m[2] ?? '') && abs(time() - (int) $m[1]) < 300, 403);
```

### Addresses inside your network

Webhooks lead only to addresses that are open to the internet, because publishers
choose them and may not be administrators. `FLIPBOOK_PRIVATE_WEBHOOKS=true` allows all.

### Another destination

One class, for example for your newsletter:

```php
use FlipbookKit\Leads\Destination;
use FlipbookKit\Models\Delivery;
use FlipbookKit\Models\LeadForm;
use Illuminate\Support\Facades\Http;

final class Newsletter implements Destination
{
    public function name(): string
    {
        return 'newsletter';
    }

    public function wants(LeadForm $form): bool
    {
        return true;
    }

    /** When this throws, it is tried again later. */
    public function send(Delivery $delivery, LeadForm $form): void
    {
        $lead = $delivery->lead;
        if ($lead->consent !== null) {
            Http::timeout(10)->post('https://newsletter.example.com/people', ['email' => $lead->email])->throw();
        }
    }
}
```

Then list it in `leads.destinations` in `config/flipbook.php`.

Or listen to the event `FlipbookKit\Events\LeadCaptured`, which has a `$lead`. It runs
while the reader waits, so leave slow work to a queue.

## Personal data

- The box for the consent is never ticked in advance, and its text is saved with each
  answer as it was at that time.
- "Ask whether you may see what each person reads" adds a second box. Only those who
  tick it appear with their name in the [statistics](statistics.md).
- "Delete" removes everything that a person entered, and the name from the statistics.
  What was sent on already has to be deleted there.
- Answers are kept until you delete them, or the publication.
- Links to a privacy policy, and what you may ask for, depend on your country. This is
  not legal advice.

From one IP address, 10 answers a minute are taken. A hidden field that only programs
fill in keeps simple ones away. There is no captcha. Behind a proxy, Laravel must know
it, as for [passwords](access.md#passwords).

With the [viewer](viewer.md) alone, the option `form` and the function `ask()` show the
same form, and your page takes the answers.
