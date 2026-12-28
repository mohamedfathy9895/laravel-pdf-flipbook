{{-- What other sites show when somebody shares the link. They run no scripts. --}}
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
