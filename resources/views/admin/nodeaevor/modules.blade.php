@extends('layouts.admin')
@section('title','Module manager')
@section('content-header')<h1>Module manager <small>Revision {{ $document['revision'] }}</small></h1>@endsection
@section('owner-desk', 'na-owner')
@section('content')
@include('partials.nodeaevor.desk-index', ['sections' => ['lifecycle' => 'Inventory settings', 'changes' => 'History', 'catalog' => 'Signed catalog']])
@if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if($safeMode)<div class="alert alert-warning">Safe mode is active. All optional module hooks are disabled.</div>@endif
@php
    $inventory = \Pterodactyl\Services\NodeAevor\Stage09\ModuleLifecycle::INVENTORY;
    $installed = $document['payload']['installed'][$inventory]['version'] ?? null;
    $hasReport = $installed === '1.1.0'
        && \Pterodactyl\Services\NodeAevor\Stage09\ModuleRegistry::active($document['payload'], $inventory, $safeMode)
        && \Pterodactyl\Services\NodeAevor\Stage09\ModuleRegistry::release($inventory, $installed);
@endphp
<p>Only bundled code can run. Importing a signed catalog checks the metadata without activating a module.</p>
<div class="na-module-list">
    @foreach($catalog as $id => $entry)
        @php($enabled = in_array($id, $document['payload']['enabled'] ?? [], true))
        <section class="box">
            <div class="box-body">
                <div class="na-module-line">
                    <h2 class="box-title">{{ $id }}</h2>
                    @if(!$entry['implemented'])
                        <span>Unavailable</span>
                    @elseif($enabled && !$safeMode)
                        <span class="na-active">Enabled</span>
                    @else
                        <span>{{ $enabled ? 'Suspended' : 'Disabled' }}</span>
                    @endif
                </div>
                <p>Bundled capabilities · {{ implode(', ', $entry['capabilities']) ?: 'None registered' }}</p>
                @if($entry['implemented'])
                    <p>Installed version {{ $document['payload']['installed'][$id]['version'] ?? '—' }} · Bundled default {{ $entry['version'] }}</p>
                    @if($id === $inventory && $hasReport)
                        <p><a href="{{ route('admin.nodeaevor.modules.inventory') }}">Inventory report (JSON)</a></p>
                    @endif
                    <form method="POST" action="{{ route('admin.nodeaevor.modules.change') }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $document['revision'] }}">
                        <input type="hidden" name="module" value="{{ $id }}">
                        <label for="pw-{{ $loop->index }}">Current password</label>
                        <input id="pw-{{ $loop->index }}" class="form-control" name="current_password" type="password" autocomplete="current-password" required>
                        <button class="btn btn-primary" name="operation" value="{{ $enabled ? 'disable' : 'enable' }}">{{ $enabled ? 'Disable' : 'Enable' }}</button>
                    </form>
                @endif
            </div>
        </section>
    @endforeach
</div>
<div class="box"><div class="box-header"><h3 class="box-title" id="desk-lifecycle" tabindex="-1">Inventory module lifecycle</h3></div><div class="box-body"><form method="POST" action="{{ route('admin.nodeaevor.modules.change') }}">@csrf<input type="hidden" name="module" value="nodeaevor.admin-inventory"><input type="hidden" name="revision" value="{{ $document['revision'] }}"><label for="module-settings">Versioned settings</label><textarea id="module-settings" class="form-control" name="settings" rows="5" maxlength="4096">{{ json_encode($document['payload']['installed']['nodeaevor.admin-inventory']['settings']??['schema'=>1,'title'=>'Installation attention','threshold'=>1,'show_suspended'=>false],JSON_PRETTY_PRINT) }}</textarea><label for="module-rollback">Revision for rollback (bundled versions only)</label><select class="form-control" id="module-rollback" name="rollback_revision" @disabled(!count($history))><option value="">Choose revision</option>@foreach($history as $item)<option value="{{ $item['revision'] }}">#{{ $item['revision'] }}</option>@endforeach</select><label for="module-lifecycle-password">Current password</label><input id="module-lifecycle-password" class="form-control" type="password" name="current_password" autocomplete="current-password" required>@if(!$installed)<button class="btn btn-default" name="operation" value="install">Register signed bundled module</button>@else <button class="btn btn-default" name="operation" value="update">Apply bundled settings migration</button> <button class="btn btn-primary" name="operation" value="configure">Save settings</button>@endif <button class="btn btn-warning" name="operation" value="rollback" @disabled(!count($history))>Restore configuration revision</button></form><p>Only code shipped with this deployment runs. Register/update requires a matching signed catalog; rollback can select a previously reviewed, bundled executable version. Version 1.1.0 adds a filtered inventory widget and an Owner-only event report. Disabled module settings remain stored.</p></div></div>
<div class="box"><div class="box-header"><h3 class="box-title" id="desk-changes" tabindex="-1">Change history</h3></div><div class="box-body table-responsive" tabindex="0" role="region" aria-label="Module changes"><table class="table"><thead><tr><th>Revision</th><th>Operation</th><th>Actor ID</th><th>Timestamp</th></tr></thead><tbody>@forelse($history as $row)<tr><td>{{ $row['revision'] }}</td><td>{{ $row['operation'] }}</td><td>{{ $row['actor_id'] }}</td><td>{{ $row['created_at'] }}</td></tr>@empty<tr><td colspan="4">No module changes recorded.</td></tr>@endforelse</tbody></table></div></div>
<div class="box"><div class="box-header"><h3 class="box-title" id="desk-catalog" tabindex="-1">Signed catalog metadata</h3></div><div class="box-body">
<p>Import a detached Ed25519-signed catalog using an operator-configured trusted key. A trusted match is required to register a version or migrate its settings. Matching status is based on the bundled version at the time of import.</p>
@if($catalogKeyConfigured)<form method="POST" enctype="multipart/form-data" action="{{ route('admin.nodeaevor.modules.catalog') }}">@csrf
<input type="hidden" name="revision" value="{{ $signedCatalog['revision'] }}"><label for="catalog-file">Signed JSON file</label><input id="catalog-file" type="file" name="catalog" required><label for="catalog-sig">Detached signature (base64)</label><input id="catalog-sig" class="form-control" name="signature" maxlength="128" required><label for="catalog-pw">Current password</label><input id="catalog-pw" class="form-control" type="password" name="current_password" autocomplete="current-password" required><button class="btn btn-primary">Verify and save catalog metadata</button></form>@else<p>No trusted catalog key configured.</p>@endif
@if($signedCatalog['revision']>0)<p>Imported catalog revision {{ $signedCatalog['revision'] }} · SHA-256 <code style="overflow-wrap:anywhere">{{ $signedCatalog['payload']['digest'] }}</code></p><table class="table"><thead><tr><th>Module</th><th>Version</th><th>Metadata</th><th>Local match at import</th></tr></thead><tbody>@foreach($signedCatalog['payload']['modules'] as $id=>$item)<tr><td>{{ $id }}</td><td>{{ $item['version'] }}</td><td>{{ $item['description'] }}</td><td>{{ $item['matches_bundled']?'Matched':'Not matched' }}</td></tr>@endforeach</tbody></table>@endif
</div></div>
@endsection
