{{-- All publications that this person may change. Works without JavaScript. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.dashboard.heading') }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('dashboard.js') }}"></script>
</head>
<body class="dashboard">
<main>
    <header>
        <h1>{{ __('flipbook::pages.dashboard.heading') }}</h1>
        @if ($mayAdd)
            <a class="button" href="{{ route('flipbook.publish') }}">{{ __('flipbook::pages.dashboard.add') }}</a>
        @endif
    </header>
    @if ($publications->isEmpty())
        <p>{{ __('flipbook::pages.dashboard.none') }}</p>
    @else
        <ul class="publications">
            @foreach ($publications as ['publication' => $publication, 'state' => $state, 'work' => $work])
                <li>
                    <h2><a dir="auto" href="{{ route('flipbook.publications.edit', $publication->id) }}">{{ $publication->title }}</a></h2>
                    <p class="about">
                        <span class="state">{{ __("flipbook::pages.states.$state") }}</span>
                        @if (in_array($state, ['scheduled', 'published'], true))
                            {{-- In the time zone of the site, until the script turns it into that of the publisher. --}}
                            <time datetime="{{ gmdate('Y-m-d\TH:i:s\Z', $publication->published_at) }}">{{ \Carbon\CarbonImmutable::createFromTimestamp($publication->published_at, config('app.timezone'))->format('Y-m-d H:i T') }}</time>
                        @endif
                        @if ($publication->password_hash !== null)
                            <span>{{ __('flipbook::pages.dashboard.password') }}</span>
                        @endif
                        @if ($publication->current_version_id !== null)
                            <a href="{{ route('flipbook.read', $publication->slug) }}" aria-label="{{ __('flipbook::pages.progress.read') }}: {{ $publication->title }}">{{ __('flipbook::pages.progress.read') }}</a>
                        @endif
                    </p>
                    @if ($work !== null)
                        <p class="work">{{ $work['text'] }} <a href="{{ $work['url'] }}" aria-label="{{ $work['action'] }}: {{ $publication->title }}">{{ $work['action'] }}</a></p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($newest || $older !== null)
        <nav aria-label="{{ __('flipbook::pages.dashboard.more') }}">
            @if ($newest)
                <a href="{{ route('flipbook.dashboard') }}">{{ __('flipbook::pages.dashboard.newest') }}</a>
            @endif
            @if ($older !== null)
                <a rel="next" href="{{ route('flipbook.dashboard', ['before' => $older]) }}">{{ __('flipbook::pages.dashboard.older') }}</a>
            @endif
        </nav>
    @endif
</main>
</body>
</html>
