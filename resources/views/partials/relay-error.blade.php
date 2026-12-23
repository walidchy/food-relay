@php($locale = request()->getPreferredLanguage(['en', 'fr']) ?? 'en')
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#ffcb38">
    <title>{{ __("relay.$title", [], $locale) }} | Food Relay</title>
    <link rel="icon" href="/mark.svg" type="image/svg+xml">
    @include('partials.relay-state-styles')
    <style>body { margin: 0; }</style>
</head>
<body>
    <main class="relay-state">
        <div class="relay-state-card">
            <p class="relay-state-brand">@include('partials.relay-mark')Food Relay</p>
            <svg class="relay-state-crate" viewBox="0 0 250 122" role="img" aria-label="{{ $code }}">
                <path d="M6 20h238v92a8 8 0 0 1-8 8H14a8 8 0 0 1-8-8Z" fill="#d1904f"/><path d="M6 53h238M6 87h238" stroke="#93592a" stroke-width="6"/><path d="M18 20h24v100H18Zm190 0h24v100h-24Z" fill="#b57238"/>
                <path d="M12 21c3-15 15-18 26-12 7-9 23-8 27 2 11-10 29-8 33 4 10-11 28-10 34 0 8-11 28-10 34 1 9-10 25-7 29 4 12-7 28-6 41 1Z" fill="#8cd09a"/>
                <rect x="56" y="34" width="138" height="72" rx="6" fill="#fff"/><path d="M56 40a6 6 0 0 1 6-6h126a6 6 0 0 1 6 6v4H56Z" fill="#e5482d"/>
                <text x="125" y="95" text-anchor="middle" font-family="'Segoe UI', system-ui, sans-serif" font-size="50" font-weight="800" fill="#2c1338" letter-spacing="-1">{{ $code }}</text>
            </svg>
            <h1>{{ __("relay.$title", [], $locale) }}</h1>
            <p class="relay-state-copy">{{ __("relay.$copy", [], $locale) }}</p>
            <a class="relay-state-action" href="{{ route('login', absolute: false) }}">{{ __('relay.back_to_workspace', [], $locale) }}</a>
        </div>
    </main>
</body>
</html>
