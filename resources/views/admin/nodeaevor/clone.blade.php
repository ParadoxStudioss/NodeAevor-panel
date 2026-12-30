@extends('layouts.admin')
@section('title','Clone configuration')
@section('content-header')<h1>Clone server configuration</h1>@endsection
@section('owner-desk', 'na-owner')
@section('content')
@include('partials.nodeaevor.desk-index', ['sections' => ['source' => 'Source', 'destination' => 'New server', 'plan' => 'Offline data plan']])
<div class="na-provision-grid">
<section class="box">
    <div class="box-header"><h2 class="box-title" id="desk-source" tabindex="-1">{{ $source->name }} <small>#{{ $source->id }}</small></h2></div>
    <div class="box-body">
        <dl class="na-capacity">
            <div><dt>Owner</dt><dd>#{{ $source->owner_id }}</dd></div>
            <div><dt>Source node</dt><dd>#{{ $source->node_id }}</dd></div>
            <div><dt>Egg</dt><dd>#{{ $manifest['egg_id'] }}</dd></div>
        </dl><p>Creates a fresh instance with new identifiers and an unused allocation. Existing files, credentials, mounts, databases, subusers and runtime overrides are not transferred. The approved egg defaults are used. The clone will not automatically start.</p><pre tabindex="0" aria-label="Source manifest">{{ json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre><a href="{{ route('admin.nests.egg.view',$manifest['egg_id']) }}">Review egg and installation script</a>
    </div>
</section>
<section class="box">
    <div class="box-header"><h2 class="box-title" id="desk-destination" tabindex="-1">New server</h2></div>
    <div class="box-body">
        <form method="POST" action="{{ route('admin.nodeaevor.clone.create',$source->id) }}">@csrf<input type="hidden" name="digest" value="{{ $digest }}"><label for="clone-name">New server name</label><input id="clone-name" name="name" class="form-control" required maxlength="191">@if(config('nodeaevor.stage10.offline_migration'))<label for="clone-node">Destination node ID (optional)</label><input id="clone-node" name="target_node" type="number" min="1" class="form-control">@endif<label for="clone-allocation">Free allocation ID on the selected node</label><input id="clone-allocation" name="allocation_id" type="number" min="1" class="form-control" required><label><input type="checkbox" name="reviewed" value="1" required> I reviewed the exact configuration and authorize a fresh server.</label><label for="clone-password">Current password</label><input id="clone-password" type="password" name="current_password" class="form-control" autocomplete="current-password" required><button class="btn btn-primary">Create configuration clone</button></form>
    </div>
</section>
</div>
<div class="box"><div class="box-header"><h2 class="box-title" id="desk-plan" tabindex="-1">Offline data plan</h2></div><div class="box-body"><p>After creating a fresh destination server, export a reviewed data-only copy plan. Both servers and Wings must be stopped before the local operator runs the companion clone tool. Each selected file is verified against its exact SHA-256 and size. No automatic transfer of configuration, credentials or databases is performed. Inspect the selected contents for secrets before exporting.</p><form method="POST" action="{{ route('admin.nodeaevor.clone.data-plan',$source->id) }}">@csrf<label for="clone-target">Destination server ID</label><input id="clone-target" class="form-control" type="number" min="1" name="destination" required>@if(config('nodeaevor.stage10.offline_migration'))<label><input type="checkbox" name="cross_node" value="1"> Cross-node offline snapshot plan (operator transports the reviewed data separately)</label>@endif<label for="clone-tree">New top-level data directory (e.g. world)</label><input id="clone-tree" class="form-control" name="tree" required maxlength="128"><label for="clone-files">Reviewed file list, relative to the selected directory</label><textarea id="clone-files" class="form-control" name="files" rows="6" required maxlength="524288" placeholder='[{"path":"region/r.0.0.mca","size":123,"sha256":"64 lowercase hex characters"}]'></textarea><label><input name="reviewed" type="checkbox" value="1" required> I reviewed every selected file, its digest, and its contents for credentials and private configuration.</label><label for="clone-data-pw">Current password</label><input id="clone-data-pw" type="password" class="form-control" name="current_password" required autocomplete="current-password"><button class="btn btn-primary">Export reviewed data plan</button></form></div></div>
@endsection
