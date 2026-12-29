{{-- Links, QR codes and texts to send around, for the publication and each article. Only for its publishers. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.sharing.heading') }}: {{ $publication->title }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('share.js') }}"></script>
</head>
<body class="publishing">
<main data-flipbook="{{ json_encode(['words' => __('flipbook::pages.sharing_words')]) }}">
    @include('flipbook::tabs', ['here' => 'share'])
    <h1 dir="auto">{{ $publication->title }}</h1>
    @if (! $public)
        <p class="work">{{ __('flipbook::pages.sharing.closed') }}</p>
    @endif
    <p>{{ __('flipbook::pages.sharing.about') }}</p>
    <ul class="publications">
        @foreach ($kits as $i => $kit)
            <li class="kit">
                <h2 dir="auto" id="kit-{{ $i }}">{{ $kit['title'] }}</h2>
                @if ($kit['author'] !== null)
                    <p dir="auto">{{ $kit['author'] }}</p>
                @endif
                @foreach (['short', 'url'] as $name)
                    <div class="field">
                        <label for="{{ $name }}-{{ $i }}">{{ __("flipbook::pages.sharing.$name") }}</label>
                        <div class="copy">
                            <input type="text" id="{{ $name }}-{{ $i }}" dir="ltr" readonly value="{{ $kit[$name] }}">
                            <button type="button" data-copy="{{ $name }}-{{ $i }}" aria-label="{{ __('flipbook::pages.sharing.copy') }}: {{ __("flipbook::pages.sharing.$name") }}, {{ $kit['title'] }}" hidden>{{ __('flipbook::pages.sharing.copy') }}</button>
                        </div>
                    </div>
                @endforeach
                <div class="field">
                    <label for="text-{{ $i }}">{{ __('flipbook::pages.sharing.text') }}</label>
                    <textarea id="text-{{ $i }}" rows="5" dir="auto" aria-describedby="text-about-{{ $i }}">{{ $kit['text'] }}</textarea>
                    <small id="text-about-{{ $i }}">{{ __('flipbook::pages.sharing.text_about') }}</small>
                </div>
                <div class="buttons">
                    <button type="button" data-copy="text-{{ $i }}" aria-label="{{ __('flipbook::pages.sharing.copy_text') }}: {{ $kit['title'] }}" hidden>{{ __('flipbook::pages.sharing.copy_text') }}</button>
                    <a data-mail="text-{{ $i }}" data-subject="{{ $kit['title'] }}" href="mailto:?subject={{ rawurlencode($kit['title']) }}&amp;body={{ rawurlencode(str_replace("\n", "\r\n", $kit['text'])) }}" aria-label="{{ __('flipbook::pages.sharing.mail') }}: {{ $kit['title'] }}">{{ __('flipbook::pages.sharing.mail') }}</a>
                    @if ($kit['picture'] !== null)
                        <a href="{{ $kit['picture'] }}" download="{{ $kit['file'] }}.jpg" aria-label="{{ __('flipbook::pages.sharing.picture') }}: {{ $kit['title'] }}">{{ __('flipbook::pages.sharing.picture') }}</a>
                    @endif
                    <button type="button" class="plain" data-qr="{{ $kit['short'] }}" data-name="{{ $kit['file'] }}" aria-label="{{ __('flipbook::pages.sharing.qr') }}: {{ $kit['title'] }}" hidden>{{ __('flipbook::pages.sharing.qr') }}</button>
                </div>
                <details>
                    <summary>{{ __('flipbook::pages.sharing.embed') }}</summary>
                    @if ($embeds)
                        <p>{{ __('flipbook::pages.sharing.embed_about') }}</p>
                        @foreach ($kit['embeds'] as $name => $code)
                            <div class="field">
                                <label for="{{ $name }}-{{ $i }}">{{ __("flipbook::pages.sharing.embeds.$name") }}</label>
                                <textarea id="{{ $name }}-{{ $i }}" class="code" rows="5" dir="ltr" readonly>{{ $code }}</textarea>
                                <button type="button" data-copy="{{ $name }}-{{ $i }}" aria-label="{{ __('flipbook::pages.sharing.copy') }}: {{ __("flipbook::pages.sharing.embeds.$name") }}, {{ $kit['title'] }}" hidden>{{ __('flipbook::pages.sharing.copy') }}</button>
                            </div>
                        @endforeach
                    @else
                        <p>{{ __('flipbook::pages.sharing.embed_none') }}</p>
                    @endif
                </details>
                <div class="qr" data-code="{{ $kit['short'] }}"></div>
            </li>
        @endforeach
    </ul>
    <p id="status" role="status"></p>
</main>
</body>
</html>
