@extends('templates/wrapper', [
    'css' => ['body' => 'bg-neutral-800'],
])

@section('container')
    <div id="modal-portal"></div>
    <div id="app"><p class="na-boot-message" role="status">Loading {{ $nodeaevorBrand['name'] }}… If the interface does not load, reload this page or contact your administrator.</p></div>
    <noscript><p class="na-boot-message">JavaScript is required for the customer panel.</p></noscript>
@endsection
