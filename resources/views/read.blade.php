{{-- The page on which a publication is read. No script or style is written into the page, so a strict content policy can stay on. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @includeWhen($preview !== null, 'flipbook::preview')
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <link rel="stylesheet" href="{{ $assets->url('flipbook.css') }}">
    <script type="module" src="{{ $assets->url('read.js') }}"></script>
</head>
<body class="reading">
    <h1 dir="auto">{{ $heading }}</h1>
    <main data-flipbook="{{ json_encode($options) }}">
        {{-- Until the viewer starts, and in browsers where it cannot. --}}
        <p>
            {{ __('flipbook::pages.loading') }}
            @if ($options['download'] !== false)
                <a href="{{ $options['download'] }}">{{ __('flipbook::pages.open_pdf') }}</a>
            @endif
        </p>
    </main>
</body>
</html>
