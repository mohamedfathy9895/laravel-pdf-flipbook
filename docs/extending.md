# Adding to it

Each of these is one new file, and one line that names it.

## A language

For the pages: copy `lang/en` to `lang/fr` and translate the values. In your own site
that is `lang/vendor/flipbook/fr`. For the viewer: copy `packages/viewer/src/locales/en.ts`
to `fr.ts` and add it to `index.ts` beside it. `direction` is `rtl` for languages written
from right to left; nothing else is needed for them.

A test fails when a language of the package lacks a text.

## A theme

Copy `packages/viewer/src/themes/light.css`, change the colours, and import it in
`reader.css`. Or set the variables in your own styles: see
[viewer.md](viewer.md#languages-and-themes). `FLIPBOOK_THEME` chooses it.

## A network for sharing

Copy a file in `packages/viewer/src/networks` and add it to `index.ts` beside it. It has a
name and the address that is opened. Nothing is loaded from the network.

## Another way to make PDFs smaller

Write a class with `FlipbookKit\Compression\Compressor` and bind it in a service provider:

```php
$this->app->bind(\FlipbookKit\Compression\Compressor::class, MyCompressor::class);
```

`compress($source, $target)` writes the smaller copy to `$target` and answers with a
`Result`; `available()` says whether it can work on this server. When there is nothing to
gain, the original is used.

## Another place for answers from forms

See [leads.md](leads.md#another-destination).

## Other pages

`php artisan vendor:publish --tag=flipbook-views` copies the templates into your site,
where you can change them. After an update of the package, compare them with the new ones.
