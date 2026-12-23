<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#2c1338">
    <meta name="description" content="Food Relay follows every food donation from the donor to the kitchen that receives it.">
    <title>Food Relay</title>
    @include('partials.relay-icons')
    @include('partials.relay-state-styles')
    <style>body { margin: 0; }</style>
    @viteReactRefresh
    @vite(['resources/js/relay.jsx'])
</head>
<body>
    <div id="app" data-demo="{{ app()->isLocal() && config('relay.demo') ? 'true' : 'false' }}">
        <main class="relay-state">
            <div class="relay-state-card">
                <p class="relay-state-brand">@include('partials.relay-mark')Food Relay</p>
                <div class="relay-boot-loading">
                    <h1><span role="status">{{ __('relay.opening_workspace') }}</span></h1>
                    <div class="relay-state-progress" aria-hidden="true"></div>
                </div>
                <noscript>
                    <style>.relay-boot-loading { display: none; }</style>
                    <h1>{{ __('relay.javascript_required') }}</h1>
                </noscript>
            </div>
        </main>
    </div>
</body>
</html>
