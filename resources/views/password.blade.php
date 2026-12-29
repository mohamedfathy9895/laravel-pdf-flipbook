{{-- Asks for the password of a publication. Works without JavaScript. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $publication->title }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
</head>
<body class="asking">
<main>
    <h1 dir="auto">{{ $publication->title }}</h1>
    @if ($link !== null)
        <p>{{ __('flipbook::pages.password.about') }}</p>
        <p><a href="{{ $link }}" target="_blank" rel="noopener">{{ __('flipbook::pages.password.outside') }}</a></p>
    @else
    {{-- Without an address, so that it goes to this page, with the page number that may be in it. --}}
    <form method="post">
        @csrf
        <div class="field">
            <label for="password">{{ __('flipbook::pages.password.label') }}</label>
            <input type="password" id="password" name="password" required autofocus autocomplete="current-password"
                aria-describedby="about{{ $error === null ? '' : ' error' }}" @if ($error !== null) aria-invalid="true" @endif>
            <small id="about">{{ __('flipbook::pages.password.about') }}</small>
        </div>
        @if ($error !== null)
            <p id="error" class="error" role="alert">{{ $error }}</p>
        @endif
        <button type="submit">{{ __('flipbook::pages.password.send') }}</button>
    </form>
    @endif
</main>
</body>
</html>
