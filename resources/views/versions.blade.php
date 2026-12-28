{{-- The PDFs that a publication has had. Only for its publishers. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.pdf.heading') }}: {{ $publication->title }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('versions.js') }}"></script>
</head>
<body class="publishing">
<main data-flipbook="{{ json_encode($options) }}">
    @include('flipbook::tabs', ['here' => 'versions'])
    <h1 dir="auto">{{ $publication->title }}</h1>
    <p><a class="button" href="{{ route('flipbook.publish', ['publication' => $publication->id]) }}">{{ __('flipbook::pages.pdf.replace') }}</a></p>
    <p>{{ __('flipbook::pages.pdf.about') }}</p>
    <ul class="publications">
        @foreach ($versions as $version)
            @php($online = $version->id === $publication->current_version_id)
            <li>
                <h2>{{ __('flipbook::pages.pdf.number', ['number' => $version->number]) }}</h2>
                <p class="about">
                    @if ($online)
                        <span class="state">{{ __('flipbook::pages.pdf.online') }}</span>
                    @endif
                    <time datetime="{{ $version->created_at->utc()->format('Y-m-d\TH:i:s\Z') }}">{{ $version->created_at->format('Y-m-d H:i T') }}</time>
                    <span>{{ __('flipbook::pages.pdf.megabytes', ['size' => number_format($version->original_bytes / 1048576, 1)]) }}</span>
                    @if ($version->page_count !== null)
                        <span>{{ __('flipbook::pages.pdf.pages', ['count' => $version->page_count]) }}</span>
                    @endif
                    @if (! $online && $version->status->value === 'ready')
                        <button type="button" class="plain" data-do="online" data-version="{{ $version->id }}" data-number="{{ $version->number }}">{{ __('flipbook::pages.pdf.back') }}</button>
                    @endif
                    @if (! $online)
                        <button type="button" class="plain" data-do="delete" data-version="{{ $version->id }}" data-number="{{ $version->number }}">{{ __('flipbook::pages.pdf.delete') }}</button>
                    @endif
                </p>
                @if ($version->status->value === 'ready' && ($notice = $version->textNotice()) !== null)
                    <p class="work">{{ $notice }}</p>
                @endif
                @if ($version->status->value !== 'ready')
                    <p class="work">{{ $version->errorMessage() ?? __('flipbook::pages.work.processing', ['percent' => $version->progress]) }}
                        <a href="{{ route('flipbook.publish', ['version' => $version->id]) }}">{{ __('flipbook::pages.work.'.($version->status->value === 'failed' ? 'solve' : 'follow')) }}</a></p>
                @endif
            </li>
        @endforeach
    </ul>
    <p id="status" role="status"></p>
</main>
</body>
</html>
