@php($locale = request()->getPreferredLanguage(['en', 'fr']) ?? 'en')
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('relay.page_not_found', [], $locale) }} | Food Relay</title>
    @include('partials.relay-state-styles')
    <style>body { margin: 0; }</style>
</head>
<body>
    <main class="relay-state">
        <div class="relay-state-card">
            <p class="relay-state-brand">Food Relay</p>
            <h1>{{ __('relay.page_not_found', [], $locale) }}</h1>
            <p class="relay-state-copy">{{ __('relay.missing_page_description', [], $locale) }}</p>
            <a class="relay-state-action" href="{{ route('login', absolute: false) }}">{{ __('relay.back_to_workspace', [], $locale) }}</a>
        </div>
    </main>
</body>
</html>
