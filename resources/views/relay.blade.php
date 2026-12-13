<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Food Relay</title>
    @viteReactRefresh
    @vite(['resources/js/relay.jsx'])
</head>
<body>
    <div id="app" data-demo="{{ app()->isLocal() && config('relay.demo') ? 'true' : 'false' }}"></div>
</body>
</html>
