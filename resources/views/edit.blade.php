{{-- The settings of one publication. Only for its publishers. The script fills in the form and saves it. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.edit.heading') }}: {{ $publication->title }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('edit.js') }}"></script>
</head>
<body class="publishing">
<main>
    <nav>
        <a href="{{ route('flipbook.dashboard') }}">{{ __('flipbook::pages.dashboard.heading') }}</a>
        <a href="{{ route('flipbook.publications.articles', $publication->id) }}">{{ __('flipbook::pages.articles.heading') }}</a>
    </nav>
    <h1 dir="auto">{{ $publication->title }}</h1>
    @if ($work !== null)
        <p class="work">{{ $work['text'] }} <a href="{{ $work['url'] }}">{{ $work['action'] }}</a></p>
    @endif
    @if ($online)
        <p>{{ __('flipbook::pages.edit.address') }} <a class="address" dir="ltr" href="{{ $options['publication']['url'] }}">{{ rawurldecode($options['publication']['url']) }}</a></p>
    @endif
    {{-- Checked by the server. Safari may refuse to send a date field that was emptied by the script. --}}
    <form data-flipbook="{{ json_encode($options) }}" autocomplete="off" novalidate>
        <fieldset name="fields" disabled>
            <div class="field">
                <label for="title">{{ __('flipbook::pages.publish.title') }}</label>
                <input type="text" id="title" name="title" maxlength="255" dir="auto" required aria-describedby="title-error">
                <p id="title-error" class="error" hidden></p>
            </div>
            <div class="field">
                <label for="slug">{{ __('flipbook::pages.edit.slug') }}</label>
                <input type="text" id="slug" name="slug" maxlength="200" dir="auto" autocapitalize="off" spellcheck="false" required aria-describedby="slug-about slug-error">
                <small id="slug-about">{{ __('flipbook::pages.edit.slug_about') }}</small>
                <p id="slug-error" class="error" hidden></p>
            </div>
            <fieldset class="field">
                <legend>{{ __('flipbook::pages.publish.direction') }}</legend>
                @foreach (['ltr', 'rtl'] as $value)
                    <label class="choice"><input type="radio" name="direction" value="{{ $value }}"> {{ __("flipbook::pages.publish.$value") }}</label>
                @endforeach
            </fieldset>
            <fieldset class="field">
                <legend>{{ __('flipbook::pages.edit.state') }}</legend>
                @foreach (['draft', 'scheduled', 'published', 'private'] as $value)
                    <div>
                        <label class="choice"><input type="radio" name="state" value="{{ $value }}" aria-describedby="about-{{ $value }}"> {{ __("flipbook::pages.states.$value") }}</label>
                        <small id="about-{{ $value }}">{{ __("flipbook::pages.edit.about.$value") }}</small>
                    </div>
                @endforeach
            </fieldset>
            <div class="field" id="dated" hidden>
                <label for="date">{{ __('flipbook::pages.edit.date') }}</label>
                <input type="datetime-local" id="date" name="date" max="9999-12-31T23:59" aria-describedby="date-about date-error">
                <small id="date-about"></small>
                <p id="date-error" class="error" hidden></p>
            </div>
            <div class="field">
                <label for="password">{{ __('flipbook::pages.password.label') }}</label>
                {{-- To be passed on to readers, so the publisher has to see it. --}}
                <input type="text" id="password" name="password" dir="auto" autocapitalize="off" spellcheck="false" aria-describedby="password-about password-error">
                <small id="password-about"></small>
                <p id="password-error" class="error" hidden></p>
                <label class="choice" id="protected" hidden><input type="checkbox" name="open"> {{ __('flipbook::pages.edit.open') }}</label>
            </div>
            <div class="buttons">
                <button type="submit">{{ __('flipbook::pages.edit.save') }}</button>
                <button type="button" id="delete" class="plain">{{ __('flipbook::pages.edit.delete') }}</button>
            </div>
        </fieldset>
        <p id="status" role="status"></p>
    </form>
</main>
</body>
</html>
