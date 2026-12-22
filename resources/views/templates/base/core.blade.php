@extends('templates/wrapper', [
    'css' => ['body' => 'bg-neutral-800'],
])

@section('container')
    <div id="modal-portal"></div>
    <div id="app"><p class="na-boot-message" role="status">Loading {{ $nodeaevorBrand['name'] }}…</p></div>
    @include('partials.nodeaevor.client-recovery')
    <noscript><p class="na-boot-message">JavaScript is required for the customer panel. @if(Auth::user()?->root_admin)<a href="/admin">Administration</a>@endif</p></noscript>
@endsection
