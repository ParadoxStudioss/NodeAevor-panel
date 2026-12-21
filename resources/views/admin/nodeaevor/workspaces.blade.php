@extends('layouts.admin')
@section('title') Workspaces @endsection
@section('content-header')<h1>NodeAevor workspaces</h1>@endsection
@section('content')
<div class="na-ops-header"><div><h2>Feature availability</h2><p class="text-muted">See which installed workspaces are configured, and the prerequisites to use them.</p></div><div class="na-ops-actions"><a class="btn btn-primary" href="/">Customer workspace</a><a class="btn btn-default" href="/?basic=1">Basic customer mode</a></div></div>
<div class="na-ops-grid na-ops-summary">
    <article><span>Compiled client entry</span><strong>{{ $clientReady?'Present':'Missing' }}</strong><p class="text-muted">Entry check only, not a complete runtime or chunk qualification.</p></article>
    <article><span>Configured workspaces</span><strong>{{ count(array_filter($items,fn($i)=>config('nodeaevor.'.$i[1]))) }} / {{ count($items) }}</strong></article>
    <article><span>Current account MFA</span><strong>{{ Auth::user()->use_totp?'Enabled':'Disabled' }}</strong></article>
</div>
@if(!$clientReady)<div class="alert alert-warning">The compiled customer entry is missing. Build production assets from the provided source and verify the manifest before deploying it.</div>@endif
<p class="text-muted">Flags are intentionally not switched here: operational features require migration, owner authorization and configuration review. Configured does not imply the current administrator can enter a particular owner-only workspace.</p>
<div class="na-ops-grid">
@foreach($items as [$title,$key,$env,$route,$requirements])
<article class="na-feature-card"><h3>{{ $title }}</h3>
<span class="label {{ config('nodeaevor.'.$key)?'label-success':'label-default' }}">{{ config('nodeaevor.'.$key)?'Configured':'Not enabled' }}</span>
<p>{{ $requirements }}</p><code>{{ $env }}=true</code>
@if($route && config('nodeaevor.'.$key))<a class="btn btn-primary" href="{{ route($route) }}">Open workspace</a>@elseif(!$route && config('nodeaevor.'.$key))<a class="btn btn-default" href="/">Open servers</a>@else<p>Enable after reviewing prerequisites.</p>@endif
</article>
@endforeach
</div>
<div class="box"><div class="box-header"><h3 class="box-title">All feature gates</h3></div><div class="box-body table-responsive">
<p>Configuration only. A true flag does not prove prerequisites, permissions, migrations, or runtime readiness.</p>
<table class="table table-striped"><thead><tr><th>Setting</th><th>Configuration path</th><th>Current state</th><th>Default</th></tr></thead><tbody>
@foreach($gates as $gate)
<tr><td><code>{{ $gate['name'] }}</code></td><td>{{ $gate['key'] }}</td><td><span class="label {{ $gate['configured']?'label-success':'label-default' }}">{{ $gate['configured']?'True':'False' }}</span></td><td>{{ $gate['default']?'True':'False' }}</td></tr>
@endforeach
</tbody></table></div></div>
@endsection
