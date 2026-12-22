<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title') · {{ $nodeaevorBrand['title'] }}</title>
        <link rel="stylesheet" href="/nodeaevor/admin-libs/bootstrap/bootstrap.min.css">
        @stack('styles')
        @include('partials.nodeaevor.head')
        @stack('scripts')
    </head>
    <body class="na-standalone">
        <a href="#workspace" class="na-skip">Skip to content</a>
        <header class="na-standalone-bar">
            <a class="na-brand" href="{{ route('index') }}">
                <img class="na-logo-dark" src="{{ $nodeaevorBrand['logoDark'] }}" alt="">
                <img class="na-logo-light" src="{{ $nodeaevorBrand['logoLight'] }}" alt="">
                <strong>{{ $nodeaevorBrand['name'] }}</strong>
            </a>
            <div class="na-appearance">
                <button class="na-button" type="button" data-na-theme>Theme</button>
                <button class="na-button" type="button" data-na-motion>Motion</button>
            </div>
        </header>
        @yield('workspace')
    </body>
</html>
