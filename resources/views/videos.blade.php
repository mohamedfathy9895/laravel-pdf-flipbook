{{-- Videos on the pages of a publication. Only for its publishers. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.videos.heading') }}: {{ $publication->title }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('videos.js') }}"></script>
</head>
<body class="publishing">
<main>
    @include('flipbook::tabs', ['here' => 'videos'])
    <h1 dir="auto">{{ $publication->title }}</h1>
    <h2>{{ __('flipbook::pages.videos.heading') }}</h2>
    <p>{{ __('flipbook::pages.videos.about') }}</p>
    <p id="none" hidden>{{ __('flipbook::pages.videos.none') }}</p>
    <ul id="videos" class="publications"></ul>
    @if ($version !== null)
    <form data-flipbook="{{ json_encode($options) }}" autocomplete="off" novalidate>
        <h2 id="editing">{{ __('flipbook::pages.video_editor.new') }}</h2>
        <fieldset name="fields" disabled>
            <div class="field">
                <label for="title">{{ __('flipbook::pages.videos.title') }}</label>
                <input type="text" id="title" name="title" maxlength="255" dir="auto" required aria-describedby="title-about title-error">
                <small id="title-about">{{ __('flipbook::pages.videos.title_about') }}</small>
                <p id="title-error" class="error" hidden></p>
            </div>
            <fieldset class="field">
                <legend>{{ __('flipbook::pages.videos.from') }}</legend>
                @foreach (['address', 'file'] as $value)
                    <label class="choice"><input type="radio" name="from" value="{{ $value }}"> {{ __("flipbook::pages.videos.sources.$value") }}</label>
                @endforeach
            </fieldset>
            <div class="field" id="addressed">
                <label for="address">{{ __('flipbook::pages.videos.address') }}</label>
                <input type="text" inputmode="url" id="address" name="address" maxlength="500" dir="ltr" autocapitalize="off" spellcheck="false" aria-describedby="address-about address-error">
                <small id="address-about" dir="auto">{{ __('flipbook::pages.videos.address_about') }}</small>
                <p id="address-error" class="error" hidden></p>
            </div>
            <div class="field" id="chosen" hidden>
                <label for="file">{{ __('flipbook::pages.videos.file') }}</label>
                <input type="file" id="file" name="file" accept="video/mp4,video/webm" aria-describedby="file-about file-error">
                <small id="file-about">{{ __('flipbook::pages.videos.file_about', ['megabytes' => $megabytes]) }}</small>
                <p id="file-error" class="error" hidden></p>
            </div>
            <div class="field">
                <label for="page">{{ __('flipbook::pages.videos.page') }}</label>
                <input type="number" id="page" name="page" min="1" max="{{ $options['pages'] }}" required aria-describedby="page-error">
                <p id="page-error" class="error" hidden></p>
            </div>
            <p id="place">{{ __('flipbook::pages.videos.place') }}</p>
            {{-- For the mouse and fingers. The fields below do the same. --}}
            <div id="paper"></div>
            <div class="quarters" role="group" aria-labelledby="place">
                @foreach (['x', 'y', 'width', 'height'] as $name)
                    <div class="field">
                        <label for="{{ $name }}">{{ __("flipbook::pages.videos.$name") }}</label>
                        <input type="number" id="{{ $name }}" name="{{ $name }}" min="0" max="100" step="0.1" required aria-describedby="{{ $name }}-error">
                        <p id="{{ $name }}-error" class="error" hidden></p>
                    </div>
                @endforeach
            </div>
            <div class="buttons">
                <button type="submit">{{ __('flipbook::pages.edit.save') }}</button>
                <button type="button" id="stop" class="plain" hidden>{{ __('flipbook::pages.articles.stop') }}</button>
            </div>
        </fieldset>
        <p id="status" role="status"></p>
        <progress id="progress" max="1" aria-labelledby="status" hidden></progress>
    </form>
    @endif
</main>
</body>
</html>
