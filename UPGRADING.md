# From one version to the next

## Always

```
composer update mohamedfathy9895/laravel-pdf-flipbook
php artisan migrate
php artisan vendor:publish --tag=flipbook-assets --force
php artisan flipbook:doctor
```

If you copied the settings, templates or texts of the package into your site, compare them
with the new ones. New settings have defaults, so an old file goes on working.

## What a version number promises

Versions follow [Semantic Versioning](https://semver.org). As long as they begin with `0.`, a
change of the second number (0.1 to 0.2) can break something, and what breaks is written
below. A change of the third never does.

This is what we keep stable:

- the settings, the commands and the events
- the addresses for readers, short links and the code for other websites, for as long as
  possible beyond that
- the options, methods and events of the viewer
- the public methods of `Publication`, `Article`, `Version`, `Lead`, `ShortLink` and
  `Processor` that the documentation names, and the interfaces `Compressor` and `Destination`

Everything else can change at any time, above all the tables, the templates and the classes in
`FlipbookKit\Http`.

PHP and Laravel are supported for as long as they get security fixes themselves. Dropping one is
a change of the second number.

## 0.1

The first version. Nothing to do.
