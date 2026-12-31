<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <title>{{ $nodeaevorBrand['title'] }}</title>

        @section('meta')
            <meta charset="utf-8">
            <meta http-equiv="X-UA-Compatible" content="IE=edge">
            <meta content="width=device-width, initial-scale=1" name="viewport">
            <meta name="csrf-token" content="{{ csrf_token() }}">
            <meta name="robots" content="noindex">
            @include('partials.nodeaevor.head')
            <link rel="stylesheet" href="/nodeaevor/workspace.css?v=7">
            <link rel="stylesheet" href="/nodeaevor/outcomes.css?v=1">
            <link rel="stylesheet" href="/nodeaevor/resources.css?v=3">
            @if (strtoupper($nodeaevorBrand["accent"]) === "#69A8FF" && strtoupper($nodeaevorBrand["canvas"]) === "#0E131B")
                <style>html[data-theme="dark"] .na-client { --accent: #7ddac9; --onAccent: #0c211e; --canvas: #101214; --info: var(--accent); }</style>
            @endif
        @show

        @section('user-data')
            @if(!is_null(Auth::user()))
                <script>
                    window.PterodactylUser = @json(Auth::user()->toVueObject(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                </script>
            @endif
            @if(!empty($siteConfiguration))
                <script>
                    window.SiteConfiguration = @json($siteConfiguration, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                </script>
            @endif
        @show

        @yield('assets')

        @include('layouts.scripts')
    </head>
    @php($clientReady = \Pterodactyl\Services\NodeAevor\ClientAssets::ready(public_path('assets')))
    <body class="na-client {{ $css['body'] ?? 'bg-neutral-50' }}">
        @section('content')
            @yield('above-container')
            @yield('container')
            @yield('below-container')
        @show
        @section('scripts')
            @unless(request()->query('basic') === '1')
                @if($clientReady)
                    {!! $asset->js('main.js') !!}
                @endif
            @endunless
            <script defer src="/nodeaevor/client-recovery.js?v=1"></script>
        @show
    </body>
</html>
