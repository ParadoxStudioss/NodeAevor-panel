@extends('templates/wrapper', [
    'css' => ['body' => 'bg-neutral-900']
])

@section('container')
    <div id="app"><p class="na-boot-message" role="status">Loading {{ $nodeaevorBrand['name'] }}… If the sign-in interface does not load, reload this page or contact your administrator.</p></div>
    <noscript><p class="na-boot-message">JavaScript is required to sign in.</p></noscript>
@endsection
