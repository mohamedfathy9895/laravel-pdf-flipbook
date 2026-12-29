{{-- What was read. Only for the publishers of the publication. See docs/statistics.md. --}}
@php($time = \FlipbookKit\Http\StatisticsController::time(...))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.statistics.heading') }}: {{ $publication->title }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('statistics.js') }}"></script>
</head>
<body class="publishing statistics">
<main>
    @include('flipbook::tabs', ['here' => 'statistics'])
    <h1 dir="auto">{{ $publication->title }}</h1>
    @if (! $enabled)
        <p class="work">{{ __('flipbook::pages.statistics.off') }}</p>
    @endif
    <nav class="periods" aria-label="{{ __('flipbook::pages.statistics.period') }}">
        @foreach ($periods as $days_)
            <a href="{{ route('flipbook.publications.statistics', ['publication' => $publication->id, 'days' => $days_]) }}" @if ($days_ === $period) aria-current="page" @endif>{{ __('flipbook::pages.statistics.days', ['days' => $days_]) }}</a>
        @endforeach
        <a href="{{ route('flipbook.statistics.export', ['publication' => $publication->id, 'days' => $period]) }}">{{ __('flipbook::pages.statistics.export') }}</a>
    </nav>
    <dl class="tiles">
        @foreach ($tiles as $name => $value)
            <div>
                <dt>{{ __("flipbook::pages.statistics.tiles.$name") }}</dt>
                <dd><bdi>{{ $value }}</bdi></dd>
            </div>
        @endforeach
    </dl>
    @if ($visits === 0)
        <p>{{ __('flipbook::pages.statistics.none') }}</p>
    @endif

    <section>
        <h2>{{ __('flipbook::pages.statistics.daily') }}</h2>
        @include('flipbook::bars', ['chart' => $daily, 'unit' => 'visits'])
        <details>
            <summary>{{ __('flipbook::pages.statistics.table') }}</summary>
            <div class="scroll" tabindex="0" role="region" aria-label="{{ __('flipbook::pages.statistics.daily') }}"><table>
                <thead><tr><th scope="col">{{ __('flipbook::pages.statistics.day') }}</th><th scope="col">{{ __('flipbook::pages.statistics.tiles.visits') }}</th><th scope="col">{{ __('flipbook::pages.statistics.tiles.readers') }}</th><th scope="col">{{ __('flipbook::pages.statistics.time') }}</th></tr></thead>
                <tbody>
                @foreach (array_reverse($days, true) as $day => $row)
                    <tr><th scope="row"><bdi>{{ $day }}</bdi></th><td>{{ $row['visits'] }}</td><td>{{ $row['readers'] }}</td><td><bdi>{{ $time($row['seconds']) }}</bdi></td></tr>
                @endforeach
                </tbody>
            </table></div>
        </details>
    </section>

    @if ($pages !== [])
        <section>
            <h2>{{ __('flipbook::pages.statistics.paged') }}</h2>
            <p>{{ __('flipbook::pages.statistics.paged_about') }}</p>
            <div dir="{{ $publication->direction }}">@include('flipbook::bars', ['chart' => $paged, 'unit' => 'views'])</div>
            <h3>{{ __('flipbook::pages.statistics.heat') }}</h3>
            <p class="scale" aria-hidden="true">{{ __('flipbook::pages.statistics.less') }} @for ($i = 0; $i <= 6; $i++)<span class="heat-{{ $i }}"></span>@endfor {{ __('flipbook::pages.statistics.more') }}</p>
            <ol class="heat" dir="{{ $publication->direction }}">
                @foreach ($pages as $page)
                    @php($tip = __('flipbook::pages.statistics.page_tip', ['page' => $page['page'], 'views' => $page['views'], 'average' => $time($page['average'])]))
                    <li><a class="heat-{{ $page['heat'] }}" href="{{ $publication->url() }}?page={{ $page['page'] }}" data-tip="{{ $tip }}" aria-label="{{ $tip }}">{{ $page['page'] }}</a></li>
                @endforeach
            </ol>
            <details>
                <summary>{{ __('flipbook::pages.statistics.table') }}</summary>
                <div class="scroll" tabindex="0" role="region" aria-label="{{ __('flipbook::pages.statistics.paged') }}"><table>
                    <thead><tr>@foreach (['page_number', 'views', 'average', 'time', 'left'] as $name)<th scope="col">{{ __("flipbook::pages.statistics.$name") }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($pages as $page)
                        <tr><th scope="row">{{ $page['page'] }}</th><td>{{ $page['views'] }}</td><td><bdi>{{ $time($page['average']) }}</bdi></td><td><bdi>{{ $time($page['seconds']) }}</bdi></td><td>{{ $page['left'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </details>
        </section>
    @endif

    @foreach ($tables as $kind => $rows)
        <section>
            <h2>{{ __("flipbook::pages.statistics.tables.$kind") }}</h2>
            <table>
                <thead><tr><th scope="col">{{ __("flipbook::pages.statistics.names.$kind") }}</th><th scope="col">{{ __('flipbook::pages.statistics.count') }}</th>@if ($kind === 'article')<th scope="col">{{ __('flipbook::pages.statistics.time') }}</th>@endif</tr></thead>
                <tbody>
                @foreach ($rows as [$name, $count, $seconds])
                    <tr><th scope="row"><bdi>{{ $name }}</bdi></th><td>{{ $count }}</td>@if ($kind === 'article')<td><bdi>{{ $time($seconds) }}</bdi></td>@endif</tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endforeach

    @if ($people !== [])
        <section>
            <h2>{{ __('flipbook::pages.statistics.people') }}</h2>
            <p>{{ __('flipbook::pages.statistics.people_about') }}</p>
            <div class="scroll" tabindex="0" role="region" aria-label="{{ __('flipbook::pages.statistics.people') }}"><table>
                <thead><tr>@foreach (['name', 'tiles.visits', 'most_pages', 'time', 'last_visit', 'remove'] as $name)<th scope="col">{{ __("flipbook::pages.statistics.$name") }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($people as $person)
                    <tr>
                        <th scope="row"><bdi>{{ $person['name'] }}</bdi></th><td>{{ $person['visits'] }}</td><td>{{ $person['pages'] }}</td><td><bdi>{{ $time($person['seconds']) }}</bdi></td><td><bdi>{{ $person['last'] }}</bdi></td>
                        <td><form method="post" action="{{ route('flipbook.statistics.forget', ['publication' => $publication->id, 'days' => $period]) }}" data-confirm="{{ __('flipbook::pages.statistics.confirm', ['name' => $person['name']]) }}">
                            @csrf
                            <input type="hidden" name="person" value="{{ $person['key'] }}">
                            <button type="submit" class="plain" aria-label="{{ __('flipbook::pages.statistics.remove') }}: {{ $person['name'] }}">{{ __('flipbook::pages.statistics.remove') }}</button>
                        </form></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </section>
    @endif

    <p class="small">{{ __('flipbook::pages.statistics.readers_about') }} {{ __('flipbook::pages.statistics.filtered', ['count' => $filtered]) }} {{ __('flipbook::pages.statistics.keep', ['days' => $keep]) }}</p>
</main>
</body>
</html>
