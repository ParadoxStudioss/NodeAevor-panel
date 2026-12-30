@extends('layouts.admin')
@section('title','Provisioning templates')
@section('content-header')<h1>Provisioning templates <small>Revision {{ $document['revision'] }}</small></h1>@endsection
@section('owner-desk', 'na-owner')
@section('content')
@include('partials.nodeaevor.desk-index', ['sections' => ['prepare' => 'Source', 'manifest' => 'Review JSON', 'library' => 'Saved templates']])
@if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
<div class="na-provision-grid">
<section class="box">
    <div class="box-header"><h2 class="box-title" id="desk-prepare" tabindex="-1">Prepare a manifest</h2></div>
    <div class="box-body">
        <p>Start with a server or an egg. Preparing a manifest replaces any unsaved edits in the review field.</p>
<form method="GET"><label for="source-server">Source server ID (configuration only)</label><input id="source-server" name="source_server" type="number" min="1" class="form-control" required><button class="btn btn-default">Extract manifest</button></form><hr>
<form method="GET"><label for="source-egg">Egg ID</label><input id="source-egg" name="egg" type="number" min="1" class="form-control" required><button class="btn btn-default">Prepare from egg</button></form>
<p class="help-block">No server credentials, environment overrides, files, users, startup overrides or allocations are copied. The egg and its effective script are bound to a reviewed digest. Imported IDs refer to local eggs.</p>
    </div>
</section>
<section class="box">
    <div class="box-header"><h2 class="box-title" id="desk-manifest" tabindex="-1">Review configuration</h2></div>
    <div class="box-body">
@if($draft)<p><a href="{{ route('admin.nests.egg.view',$draft['egg_id']) }}" target="_blank" rel="noopener">Review egg configuration and installation script</a></p>@endif
<form method="POST" action="{{ route('admin.nodeaevor.templates.change') }}">@csrf<input type="hidden" name="revision" value="{{ $document['revision'] }}"><label for="manifest">Manifest JSON (copy to export, paste to import)</label><textarea id="manifest" name="manifest" class="form-control" rows="16" maxlength="16384" required>{{ $draft?json_encode($draft,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES):'' }}</textarea><label><input type="checkbox" name="reviewed" value="1" required> I reviewed the target egg, scripts and image.</label><br><label for="save-pw">Current password</label><input id="save-pw" name="current_password" type="password" class="form-control" required autocomplete="current-password"><button name="operation" value="save" class="btn btn-primary">Save reviewed template</button></form>
    </div>
</section>
</div>
<h2 id="desk-library" tabindex="-1">Saved templates</h2>
<div class="na-template-library">@forelse($document['payload']['items']??[] as $id=>$item)<div class="box box-solid"><div class="box-header"><h3 class="box-title">{{ $item['name'] }}</h3></div><div class="box-body"><dl class="na-capacity">
    <div><dt>Memory</dt><dd>{{ number_format($item['memory']) }} MiB</dd></div>
    <div><dt>Disk</dt><dd>{{ number_format($item['disk']) }} MiB</dd></div>
    <div><dt>CPU</dt><dd>{{ $item['cpu'] }}%</dd></div>
</dl><p><a href="{{ route('admin.nests.egg.view',$item['egg_id']) }}">Egg #{{ $item['egg_id'] }}</a> · {{ $item['image'] }}</p><details><summary>Export manifest</summary><pre tabindex="0" aria-label="Saved manifest">{{ json_encode($item,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre></details>
<details><summary>Provision from this template</summary>
<form method="POST" action="{{ route('admin.nodeaevor.templates.change') }}">@csrf<input type="hidden" name="revision" value="{{ $document['revision'] }}"><input type="hidden" name="template_id" value="{{ $id }}"><label for="name-{{ $loop->index }}">New server name</label><input id="name-{{ $loop->index }}" class="form-control" name="server_name" maxlength="191" required><label for="owner-{{ $loop->index }}">New owner ID</label><input id="owner-{{ $loop->index }}" class="form-control" name="owner_id" type="number" min="1" required><label for="node-{{ $loop->index }}">Node ID</label><input id="node-{{ $loop->index }}" class="form-control" name="node_id" type="number" min="1" required><label for="allocation-{{ $loop->index }}">Free allocation ID</label><input id="allocation-{{ $loop->index }}" class="form-control" name="allocation_id" type="number" min="1" required><p class="help-block">A fresh installation using the reviewed egg defaults. No automatic start after install.</p><label><input type="checkbox" name="reviewed" value="1" required> Confirm new server and reviewed egg.</label><br><label for="provision-pw-{{ $loop->index }}">Current password</label><input id="provision-pw-{{ $loop->index }}" class="form-control" name="current_password" type="password" required autocomplete="current-password"><button name="operation" value="provision" class="btn btn-primary">Provision server</button></form></details>
<details><summary>Remove template</summary><hr>
<form method="POST" action="{{ route('admin.nodeaevor.templates.change') }}">@csrf<input type="hidden" name="revision" value="{{ $document['revision'] }}"><input type="hidden" name="template_id" value="{{ $id }}"><label for="remove-pw-{{ $loop->index }}">Current password</label><input id="remove-pw-{{ $loop->index }}" class="form-control" name="current_password" type="password" required autocomplete="current-password"><button name="operation" value="remove" class="btn btn-danger">Remove template only</button></form></details>
</div></div>
@empty
    <p class="na-blank">No saved templates. Review and save a manifest to make it available here.</p>
@endforelse
</div>
@endsection
