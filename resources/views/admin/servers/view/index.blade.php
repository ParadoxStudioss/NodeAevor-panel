@extends('layouts.admin')

@section('title')
    Server — {{ $server->name }}
@endsection

@section('content-header')
    <h1>{{ $server->name }}<small>{{ str_limit($server->description) }}</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li><a href="{{ route('admin.servers') }}">Servers</a></li>
        <li class="active">{{ $server->name }}</li>
    </ol>
@endsection

@section('content')
@include('admin.servers.partials.navigation')
<div class="na-entity-form na-server-overview">
@if($server->status)
    <p role="status" class="na-install-state {{ in_array($server->status, [$server::STATUS_INSTALL_FAILED, $server::STATUS_REINSTALL_FAILED]) ? 'na-failed' : '' }}">
        {{ [$server::STATUS_INSTALLING => 'Installing', $server::STATUS_INSTALL_FAILED => 'Installation failed',
            $server::STATUS_REINSTALL_FAILED => 'Reinstallation failed', $server::STATUS_SUSPENDED => 'Suspended',
            $server::STATUS_RESTORING_BACKUP => 'Restoring backup'][$server->status] ?? $server->status }}
        <a href="{{ route('admin.servers.view.manage', $server->id) }}">Review actions</a>
    </p>
@endif
<div class="row">
    <div class="col-sm-8">
        <div class="row">
            <div class="col-xs-12">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title">Server configuration</h3>
                    </div>
                    <div class="box-body table-responsive no-padding">
                        <table class="table table-hover">
                            <tr>
                                <th scope="row">Internal Identifier</th>
                                <td><code>{{ $server->id }}</code></td>
                            </tr>
                            <tr>
                                <th scope="row">External Identifier</th>
                                @if(is_null($server->external_id))
                                    <td><span class="text-muted">Not set</span></td>
                                @else
                                    <td><code>{{ $server->external_id }}</code></td>
                                @endif
                            </tr>
                            <tr>
                                <th scope="row">UUID / Docker Container ID</th>
                                <td><code>{{ $server->uuid }}</code></td>
                            </tr>
                            <tr>
                                <th scope="row">Current Egg</th>
                                <td>
                                    <a href="{{ route('admin.nests.view', $server->nest_id) }}">{{ $server->nest->name }}</a> ::
                                    <a href="{{ route('admin.nests.egg.view', $server->egg_id) }}">{{ $server->egg->name }}</a>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Server Name</th>
                                <td>{{ $server->name }}</td>
                            </tr>
                            <tr>
                                <th scope="row">CPU Limit</th>
                                <td>
                                    @if($server->cpu === 0)
                                        <code>Unlimited</code>
                                    @else
                                        <code>{{ $server->cpu }}%</code>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">CPU Pinning</th>
                                <td>
                                    @if($server->threads != null)
                                        <code>{{ $server->threads }}</code>
                                    @else
                                        <span class="text-muted">Not set</span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Memory / swap</th>
                                <td>
                                    @if($server->memory === 0)
                                        <code>Unlimited</code>
                                    @else
                                        <code>{{ $server->memory }}MiB</code>
                                    @endif
                                    /
                                    @if($server->swap === 0)
                                        <code data-toggle="tooltip" data-placement="top" title="Swap Space">Disabled</code>
                                    @elseif($server->swap === -1)
                                        <code data-toggle="tooltip" data-placement="top" title="Swap Space">Unlimited</code>
                                    @else
                                        <code data-toggle="tooltip" data-placement="top" title="Swap Space"> {{ $server->swap }}MiB</code>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Disk Space</th>
                                <td>
                                    @if($server->disk === 0)
                                        <code>Unlimited</code>
                                    @else
                                        <code>{{ $server->disk }}MiB</code>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Block IO Weight</th>
                                <td><code>{{ $server->io }}</code></td>
                            </tr>
                            <tr>
                                <th scope="row">Default Connection</th>
                                <td><code>{{ $server->allocation->ip }}:{{ $server->allocation->port }}</code></td>
                            </tr>
                            <tr>
                                <th scope="row">Connection Alias</th>
                                <td>
                                    @if($server->allocation->alias !== $server->allocation->ip)
                                        <code>{{ $server->allocation->alias }}:{{ $server->allocation->port }}</code>
                                    @else
                                        <span class="text-muted">No alias assigned</span>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <aside class="box na-server-links" aria-label="Server assignment">
            <h3>Owner and location</h3>
            <a href="{{ route('admin.users.view', $server->user->id) }}">
                <span>Owner</span>{{ $server->user->username }}
            </a>
            <a href="{{ route('admin.nodes.view', $server->node->id) }}">
                <span>Node</span>{{ $server->node->name }}
            </a>
        </aside>
    </div>
</div>
</div>
@endsection
