{{-- The articles of one publication. Only for its publishers. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.articles.heading') }}: {{ $publication->title }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('articles.js') }}"></script>
</head>
<body class="publishing">
<main>
    <nav>
        <a href="{{ route('flipbook.dashboard') }}">{{ __('flipbook::pages.dashboard.heading') }}</a>
        <a href="{{ route('flipbook.publications.edit', $publication->id) }}">{{ __('flipbook::pages.edit.heading') }}</a>
    </nav>
    <h1 dir="auto">{{ $publication->title }}</h1>
    <h2>{{ __('flipbook::pages.articles.heading') }}</h2>
    <p id="none" hidden>{{ __('flipbook::pages.articles.none') }}</p>
    <ul id="articles" class="publications"></ul>
    <form data-flipbook="{{ json_encode($options) }}" autocomplete="off" novalidate>
        <h2 id="editing">{{ __('flipbook::pages.article_editor.new') }}</h2>
        <fieldset name="fields" disabled>
            @foreach (['title', 'section', 'author'] as $name)
                <div class="field">
                    <label for="{{ $name }}">{{ __("flipbook::pages.articles.$name") }}</label>
                    <input type="text" id="{{ $name }}" name="{{ $name }}" maxlength="255" dir="auto" aria-describedby="{{ $name }}-error" @if ($name === 'title') required @endif @if ($name === 'section') list="sections" @endif>
                    <p id="{{ $name }}-error" class="error" hidden></p>
                </div>
            @endforeach
            <div class="field" id="addressed" hidden>
                <label for="slug">{{ __('flipbook::pages.edit.slug') }}</label>
                <input type="text" id="slug" name="slug" maxlength="200" dir="auto" autocapitalize="off" spellcheck="false" aria-describedby="slug-about slug-error">
                <small id="slug-about">{{ __('flipbook::pages.edit.slug_about') }}</small>
                <p id="slug-error" class="error" hidden></p>
            </div>
            <datalist id="sections"></datalist>
            <div class="pair">
                @foreach (['first_page', 'last_page'] as $name)
                    <div class="field">
                        <label for="{{ $name }}">{{ __("flipbook::pages.articles.$name") }}</label>
                        <input type="number" id="{{ $name }}" name="{{ $name }}" min="1" max="{{ $options['pages'] }}" aria-describedby="{{ $name }}-error" @if ($name === 'first_page') required @endif>
                        <p id="{{ $name }}-error" class="error" hidden></p>
                    </div>
                @endforeach
            </div>
            <div class="field">
                <label for="excerpt">{{ __('flipbook::pages.articles.excerpt') }}</label>
                <textarea id="excerpt" name="excerpt" rows="3" maxlength="1000" dir="auto" aria-describedby="excerpt-about excerpt-error"></textarea>
                <small id="excerpt-about">{{ __('flipbook::pages.articles.excerpt_about') }}</small>
                <p id="excerpt-error" class="error" hidden></p>
            </div>
            <fieldset class="field">
                <legend>{{ __('flipbook::pages.articles.picture') }}</legend>
                @foreach (['keep', 'page', 'file', 'none'] as $value)
                    <label class="choice" @if ($value === 'keep') id="keep" hidden @endif><input type="radio" name="picture" value="{{ $value }}"> {{ __("flipbook::pages.articles.pictures.$value") }}</label>
                @endforeach
            </fieldset>
            <div class="field" id="chosen" hidden>
                <label for="file">{{ __('flipbook::pages.articles.pictures.file') }}</label>
                <input type="file" id="file" name="file" accept="image/*" aria-describedby="file-error">
                <p id="file-error" class="error" hidden></p>
            </div>
            <div class="buttons">
                <button type="submit">{{ __('flipbook::pages.edit.save') }}</button>
                <button type="button" id="stop" class="plain" hidden>{{ __('flipbook::pages.articles.stop') }}</button>
            </div>
        </fieldset>
        <p id="status" role="status"></p>
    </form>
</main>
</body>
</html>
