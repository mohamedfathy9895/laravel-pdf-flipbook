{{-- The pages about one publication. --}}
<nav>
        <a href="{{ route('flipbook.dashboard') }}">{{ __('flipbook::pages.dashboard.heading') }}</a>
        @foreach (['edit' => 'edit', 'articles' => 'articles', 'videos' => 'videos', 'share' => 'sharing', 'versions' => 'pdf', 'leads' => 'leads', 'statistics' => 'statistics'] as $route => $texts)
            <a href="{{ route("flipbook.publications.$route", $publication->id) }}" @if ($route === $here) aria-current="page" @endif>{{ __("flipbook::pages.$texts.heading") }}</a>
        @endforeach
    </nav>
