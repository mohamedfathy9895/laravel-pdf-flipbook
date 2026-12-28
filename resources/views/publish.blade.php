{{-- The page on which a PDF is uploaded. Only for publishers. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $direction = __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.publish.heading') }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('publish.js') }}"></script>
</head>
<body class="publishing">
<main>
    <nav><a href="{{ route('flipbook.dashboard') }}">{{ __('flipbook::pages.dashboard.heading') }}</a></nav>
    <h1 dir="auto">{{ $replaced === null ? __('flipbook::pages.publish.heading') : __('flipbook::pages.pdf.new', ['title' => $replaced->title]) }}</h1>
    @if ($replaced !== null)
        <p>{{ __('flipbook::pages.pdf.new_about') }}</p>
    @endif
    <form data-flipbook="{{ json_encode($options) }}">
        {{-- Turned on by the script, without which nothing could be sent. --}}
        <fieldset name="fields" disabled>
            <div class="field">
                <label for="file">{{ __('flipbook::pages.publish.file') }}</label>
                <input type="file" id="file" name="file" accept="application/pdf,.pdf" required aria-describedby="limit">
                <small id="limit">{{ __('flipbook::pages.publish.limit', ['megabytes' => $megabytes, 'pages' => $pages]) }}</small>
            </div>
            @if ($replaced === null)
            <div class="field">
                <label for="title">{{ __('flipbook::pages.publish.title') }}</label>
                <input type="text" id="title" name="title" maxlength="255" dir="auto" autocomplete="off" aria-describedby="untitled">
                <small id="untitled">{{ __('flipbook::pages.publish.untitled') }}</small>
            </div>
            <fieldset class="field">
                <legend>{{ __('flipbook::pages.publish.direction') }}</legend>
                @foreach (['ltr', 'rtl'] as $value)
                    <label class="choice"><input type="radio" name="direction" value="{{ $value }}" @checked($value === $direction)> {{ __("flipbook::pages.publish.$value") }}</label>
                @endforeach
            </fieldset>
            <fieldset class="field">
                <legend>{{ __('flipbook::pages.publish.after') }}</legend>
                @foreach (['published', 'draft'] as $value)
                    <label class="choice"><input type="radio" name="state" value="{{ $value }}" @checked($value === 'published')> {{ __("flipbook::pages.publish.$value") }}</label>
                @endforeach
            </fieldset>
            @endif
            <button type="submit">{{ __('flipbook::pages.publish.send') }}</button>
        </fieldset>
        <p id="status" role="status"></p>
        <progress id="progress" max="1" aria-labelledby="status" hidden></progress>
        <div id="actions"></div>
    </form>
</main>
</body>
</html>
