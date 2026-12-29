{{-- The form that readers are asked to fill in, and their answers. Only for the publishers of the publication. See docs/leads.md. --}}
@php($value = static fn (string $name): mixed => old() === [] ? data_get($form, $name) : old($name))
@php($wrong = static fn (string $name): string => $errors->has($name) ? 'aria-invalid=true' : '')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('flipbook::pages.direction') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('flipbook::pages.leads.heading') }}: {{ $publication->title }}</title>
    <link rel="stylesheet" href="{{ $assets->url('pages.css') }}">
    <script type="module" src="{{ $assets->url('leads.js') }}"></script>
</head>
<body class="publishing">
<main>
    @include('flipbook::tabs', ['here' => 'leads'])
    <h1 dir="auto">{{ $publication->title }}</h1>
    @if ($errors->any())
        <p class="work" role="alert">{{ __('flipbook::pages.settings.errors.fields') }}</p>
    @elseif (request()->boolean('saved'))
        <p role="status">{{ __('flipbook::pages.settings.saved') }}</p>
    @endif
    @if ($notice !== null)
        <p class="work">{{ __("flipbook::pages.leads.notices.$notice") }}</p>
    @endif
    @if ($failed > 0)
        <form method="post" action="{{ route('flipbook.leads.retry', $publication->id) }}">
            @csrf
            <p>{{ __('flipbook::pages.leads.failed', ['count' => $failed]) }} <bdi>{{ $error }}</bdi></p>
            <button type="submit">{{ __('flipbook::pages.leads.retry') }}</button>
        </form>
    @elseif ($waiting > 0)
        <p>{{ __('flipbook::pages.leads.waiting', ['count' => $waiting]) }} @if ($error !== null)<bdi>{{ $error }}</bdi>@endif</p>
    @endif

    <h2 id="settings">{{ __('flipbook::pages.leads.settings') }}</h2>
    <form method="post" action="{{ route('flipbook.leads.form', $publication->id) }}" aria-labelledby="settings" novalidate>
        @csrf
        <div class="field">
            <label class="choice"><input type="checkbox" name="active" value="1" @checked($value('active'))> {{ __('flipbook::pages.leads.labels.active') }}</label>
        </div>
        <fieldset class="field">
            <legend>{{ __('flipbook::pages.leads.labels.place') }}</legend>
            @foreach (\FlipbookKit\Models\LeadForm::PLACES as $place)
                <div><label class="choice"><input type="radio" name="place" value="{{ $place }}" @checked($value('place') === $place)> {{ __("flipbook::pages.leads.places.$place") }}</label></div>
            @endforeach
        </fieldset>
        <div class="field">
            <label for="free_pages">{{ __('flipbook::pages.leads.labels.free_pages') }}</label>
            <input type="number" id="free_pages" name="free_pages" min="1" value="{{ $value('free_pages') }}" aria-describedby="free_pages-error" {{ $wrong('free_pages') }}>
            @include('flipbook::error', ['name' => 'free_pages'])
        </div>
        <div class="field">
            <label class="choice"><input type="checkbox" name="required" value="1" @checked($value('required')) aria-describedby="required-about"> {{ __('flipbook::pages.leads.labels.required') }}</label>
            <small id="required-about">{{ __('flipbook::pages.leads.required_about') }}</small>
        </div>
        @foreach (['title' => 255, 'text' => 2000, 'button' => 100] as $name => $most)
            <div class="field">
                <label for="{{ $name }}">{{ __("flipbook::pages.leads.labels.$name") }}</label>
                @if ($name === 'text')
                    <textarea id="text" name="text" rows="3" dir="auto" maxlength="{{ $most }}" aria-describedby="text-about text-error" {{ $wrong('text') }}>{{ $value('text') }}</textarea>
                @else
                    <input type="text" id="{{ $name }}" name="{{ $name }}" dir="auto" maxlength="{{ $most }}" value="{{ $value($name) }}" aria-describedby="{{ $name }}-about {{ $name }}-error" {{ $wrong($name) }}>
                @endif
                <small id="{{ $name }}-about">{{ __('flipbook::pages.leads.default') }}</small>
                @include('flipbook::error', ['name' => $name])
            </div>
        @endforeach
        <p>{{ __('flipbook::pages.leads.email_about') }}</p>
        <div class="quarters">
            @foreach (\FlipbookKit\Models\LeadForm::FIELDS as $field)
                <div class="field">
                    <label for="ask-{{ $field }}">{{ __("flipbook::pages.leads.fields.$field") }}</label>
                    <select id="ask-{{ $field }}" name="ask[{{ $field }}]">
                        @foreach (['off', 'optional', 'required'] as $choice)
                            <option value="{{ $choice }}" @selected($value("ask.$field") === $choice)>{{ __("flipbook::pages.leads.ask.$choice") }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </div>
        <div class="field">
            <label for="question">{{ __('flipbook::pages.leads.labels.question') }}</label>
            <input type="text" id="question" name="question" dir="auto" maxlength="255" value="{{ $value('question') }}" aria-describedby="question-error" {{ $wrong('question') }}>
            @include('flipbook::error', ['name' => 'question'])
        </div>
        <div class="field">
            <label for="consent">{{ __('flipbook::pages.leads.labels.consent') }}</label>
            <textarea id="consent" name="consent" rows="3" dir="auto" maxlength="2000" aria-describedby="consent-about consent-error" {{ $wrong('consent') }}>{{ $value('consent') }}</textarea>
            <small id="consent-about">{{ __('flipbook::pages.leads.consent_about') }}</small>
            @include('flipbook::error', ['name' => 'consent'])
            <label class="choice"><input type="checkbox" name="consent_required" value="1" @checked($value('consent_required'))> {{ __('flipbook::pages.leads.labels.consent_required') }}</label>
        </div>
        <div class="field">
            <label class="choice"><input type="checkbox" name="tracking" value="1" @checked($value('tracking')) aria-describedby="tracking-about"> {{ __('flipbook::pages.leads.labels.tracking') }}</label>
            <small id="tracking-about">{{ __('flipbook::pages.leads.tracking_about') }}</small>
        </div>
        @foreach (['privacy_url' => 'url', 'mail_to' => 'email', 'webhook_url' => 'url'] as $name => $type)
            <div class="field">
                <label for="{{ $name }}">{{ __("flipbook::pages.leads.labels.$name") }}</label>
                <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" dir="ltr" value="{{ $value($name) }}" aria-describedby="{{ $name }}-error" {{ $wrong($name) }}>
                @include('flipbook::error', ['name' => $name])
            </div>
        @endforeach
        @if ($form->webhook_secret !== null)
            <div class="field">
                <label for="secret">{{ __('flipbook::pages.leads.secret') }}</label>
                <input type="text" id="secret" dir="ltr" readonly value="{{ $form->webhook_secret }}">
            </div>
        @endif
        <button type="submit">{{ __('flipbook::pages.edit.save') }}</button>
    </form>

    <h2 id="answers">{{ __('flipbook::pages.leads.answers', ['count' => $count]) }}</h2>
    @if ($count === 0)
        <p>{{ __('flipbook::pages.leads.none') }}</p>
    @else
        <p><a href="{{ route('flipbook.leads.export', $publication->id) }}">{{ __('flipbook::pages.statistics.export') }}</a></p>
        <ul class="publications">
            @foreach ($leads as $lead)
                <li>
                    <h3><bdi>{{ $lead->email }}</bdi></h3>
                    <p class="about">
                        <time datetime="{{ $lead->created_at->utc()->format('Y-m-d\TH:i:s\Z') }}">{{ $lead->created_at->format('Y-m-d H:i T') }}</time>
                        @foreach (\FlipbookKit\Models\LeadForm::FIELDS as $field)
                            @if ($lead->$field !== null)
                                <span>{{ __("flipbook::pages.leads.fields.$field") }}: <bdi>{{ $lead->$field }}</bdi></span>
                            @endif
                        @endforeach
                        @if ($lead->answer !== null)
                            <span><bdi>{{ $lead->question }}</bdi>: <bdi>{{ $lead->answer }}</bdi></span>
                        @endif
                        <span>{{ __('flipbook::pages.leads.fields.consent') }}: {{ __('flipbook::pages.leads.'.($lead->consent === null ? 'no' : 'yes')) }}</span>
                    </p>
                    <form class="bare" method="post" action="{{ route('flipbook.leads.destroy', $lead->id) }}" data-confirm="{{ __('flipbook::pages.leads.confirm', ['email' => $lead->email]) }}">
                        @csrf
                        <button type="submit" class="plain" aria-label="{{ __('flipbook::pages.leads.delete') }}: {{ $lead->email }}">{{ __('flipbook::pages.leads.delete') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
        <nav>
            @if ($newest)
                <a href="{{ route('flipbook.publications.leads', $publication->id) }}">{{ __('flipbook::pages.dashboard.newest') }}</a>
            @endif
            @if ($older !== null)
                <a href="{{ route('flipbook.publications.leads', ['publication' => $publication->id, 'before' => $older]) }}">{{ __('flipbook::pages.dashboard.older') }}</a>
            @endif
        </nav>
    @endif
</main>
</body>
</html>
