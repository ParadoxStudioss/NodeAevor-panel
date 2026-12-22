@extends('templates/wrapper', [
    'css' => ['body' => 'bg-neutral-900']
])

@section('container')
    <div id="app"><p class="na-boot-message" role="status">Loading {{ $nodeaevorBrand['name'] }}… If the sign-in interface does not load, reload this page or contact your administrator.</p></div>
    @unless(\Pterodactyl\Services\NodeAevor\ClientAssets::ready(public_path('assets')))
    <p class="na-boot-message" role="alert">The sign-in assets are not installed. Ask your administrator to build and install the production customer bundle. Authentication has not been bypassed.</p>
    @endunless
    <noscript><p class="na-boot-message">JavaScript is required to sign in.</p></noscript>
@endsection
