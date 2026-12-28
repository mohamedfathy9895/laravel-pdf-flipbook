{{-- A list of articles for any page of the site. See docs/articles.md. --}}
<section {{ $attributes->class('flipbook-highlights') }} @if ($heading !== null) aria-label="{{ $heading }}" @endif>
    @if ($heading !== null)
        <h2>{{ $heading }}</h2>
    @endif
    <ul>
        @foreach ($articles as $article)
            <li>
                <a href="{{ $article->url() }}" data-flipbook-publication="{{ $article->publication_id }}" data-flipbook-page="{{ $article->first_page }}">
                    @if ($article->pictureUrl() !== null)
                        <img src="{{ $article->pictureUrl() }}" alt="" loading="lazy">
                    @endif
                    @if ($article->section !== null)
                        <span class="flipbook-section" dir="auto">{{ $article->section }}</span>
                    @endif
                    <strong dir="auto">{{ $article->title }}</strong>
                </a>
                @if ($article->author !== null)
                    <span class="flipbook-author" dir="auto">{{ $article->author }}</span>
                @endif
                @if ($article->excerpt !== null)
                    <p dir="auto">{{ $article->excerpt }}</p>
                @endif
            </li>
        @endforeach
    </ul>
</section>
