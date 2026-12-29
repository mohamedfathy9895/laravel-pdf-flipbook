{{-- What other sites show when somebody shares the link. They run no scripts. --}}
<link rel="canonical" href="{{ $preview->url }}">
@if ($preview->oembed !== null)
    <link rel="alternate" type="application/json+oembed" href="{{ $preview->oembed }}" title="{{ $preview->title }}">
@endif
@if ($preview->description !== null)
    <meta name="description" content="{{ $preview->description }}">
    <meta property="og:description" content="{{ $preview->description }}">
@endif
    <meta property="og:type" content="{{ $preview->article ? 'article' : 'website' }}">
    <meta property="og:title" content="{{ $preview->title }}">
    <meta property="og:url" content="{{ $preview->url }}">
    <meta property="og:site_name" content="{{ $preview->site }}">
@if ($preview->author !== null)
    <meta name="author" content="{{ $preview->author }}">
@endif
@if ($preview->image !== null)
    <meta property="og:image" content="{{ $preview->image }}">
    <meta property="og:image:type" content="image/jpeg">
@if ($preview->wide)
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
@endif
@endif
    <meta name="twitter:card" content="{{ $preview->wide ? 'summary_large_image' : 'summary' }}">
    {{-- Data, not a script: a strict content policy lets it pass. --}}
    <script type="application/ld+json">{!! json_encode($preview->data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
