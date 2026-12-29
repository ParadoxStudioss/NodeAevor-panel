@extends('layouts.admin')
@section('title', 'Servers')
@section('content-header')
    <h1>Servers<small>Manage installations, ownership and connections.</small></h1>
    <a href="{{ route('admin.servers.new') }}" class="btn btn-primary"><i class="fa fa-plus" aria-hidden="true"></i> Create server</a>
@endsection
@section('content')
@include('admin.partials.directory-search', ['index' => 'admin.servers', 'hint' => 'Search servers', 'field' => '*', 'total' => $servers->total()])
@if($servers->isEmpty())
    <p class="na-directory-empty">No servers found.</p>
@else
<div class="na-directory">
    <table class="table" aria-label="Servers" role="table">
        <thead role="rowgroup">
            <tr role="row">@foreach(['Server', 'Owner', 'Node', 'Connection', 'Panel state', 'Workspace'] as $column)<th role="columnheader" scope="col">{{ $column }}</th>@endforeach</tr>
        </thead>
        <tbody role="rowgroup">
            @foreach($servers as $server)
                <tr data-server="{{ $server->uuidShort }}" role="row">
                    <td role="cell"><a href="{{ route('admin.servers.view', $server->id) }}">{{ $server->name }}</a><small>{{ $server->uuid }}</small></td>
                    <td role="cell" data-label="Owner"><a href="{{ route('admin.users.view', $server->user->id) }}">{{ $server->user->username }}</a></td>
                    <td role="cell" data-label="Node"><a href="{{ route('admin.nodes.view', $server->node->id) }}">{{ $server->node->name }}</a></td>
                    <td role="cell" data-label="Connection"><code>{{ $server->allocation->alias }}:{{ $server->allocation->port }}</code></td>
                    <td role="cell" data-label="Panel state">
                        <span class="na-install-state" data-state="{{ $server->status ?? 'installed' }}">
                            {{ match ($server->status) {
                                null => 'Installed',
                                $server::STATUS_INSTALL_FAILED => 'Install failed',
                                $server::STATUS_REINSTALL_FAILED => 'Reinstall failed',
                                $server::STATUS_INSTALLING => 'Installing',
                                $server::STATUS_SUSPENDED => 'Suspended',
                                $server::STATUS_RESTORING_BACKUP => 'Restoring backup',
                                default => 'Unknown',
                            } }}
                        </span>
                    </td>
                    <td role="cell" data-label="Workspace"><a href="/server/{{ $server->uuidShort }}" aria-label="Open {{ $server->name }} workspace">Open <i class="fa fa-angle-right" aria-hidden="true"></i></a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
{{ $servers->withQueryString()->links() }}
@endsection
