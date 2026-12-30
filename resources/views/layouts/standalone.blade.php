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
        <link rel="stylesheet" href="/nodeaevor/staff.css?v=2">
        @if(strtoupper($nodeaevorBrand['accent']) === '#69A8FF' && strtoupper($nodeaevorBrand['canvas']) === '#0E131B')
            <style>html[data-theme="dark"] .na-standalone { --accent:#7ddac9; --onAccent:#0c211e; --canvas:#101214; --info:var(--accent); }</style>
        @endif
        @stack('scripts')
    </head>
    <body class="na-standalone">
        <a href="#workspace" class="na-skip">Skip to content</a>
        <header class="na-standalone-bar">
            <a class="na-brand" href="{{ route('index') }}">
                @include('partials.nodeaevor.symbol')
                <strong>{{ $nodeaevorBrand['name'] }}</strong>
            </a>
            <div class="na-appearance">
                <button class="na-button" type="button" data-na-theme>Theme</button>
                <button class="na-button" type="button" data-na-motion>Motion</button>
            </div>
        </header>
        @if(request()->routeIs('nodeaevor.staff.*'))
            <div class="na-staff-shell">
                @include('partials.nodeaevor.staff-nav')
                @yield('workspace')
            </div>
            <script src="/nodeaevor/staff.js?v=1" defer></script>
        @else
            @yield('workspace')
        @endif
    </body>
</html>
