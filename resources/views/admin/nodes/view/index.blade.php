@extends('layouts.admin')

@section('title')
    {{ $node->name }}
@endsection

@section('content-header')
    <h1>{{ $node->name }}<small>{{ $node->fqdn }} · {{ $node->servers_count }} hosted servers</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li><a href="{{ route('admin.nodes') }}">Nodes</a></li>
        <li class="active">{{ $node->name }}</li>
    </ol>
@endsection

@section('content')
@if(config('nodeaevor.stage11.enabled'))
    <div class="na-node-overview-link">
        <div><strong>Node telemetry</strong><span>Host health, resource trends, and recent events</span></div>
        <a class="btn btn-primary" href="{{ route('nodeaevor.staff.monitoring.detail', $node->id) }}">Open node inspector</a>
    </div>
@endif
<div class="row">
    <div class="col-xs-12">
        <div class="nav-tabs-custom nav-tabs-floating">
            <ul class="nav nav-tabs">
                <li class="active"><a href="{{ route('admin.nodes.view', $node->id) }}">About</a></li>
                <li><a href="{{ route('admin.nodes.view.settings', $node->id) }}">Settings</a></li>
                <li><a href="{{ route('admin.nodes.view.configuration', $node->id) }}">Configuration</a></li>
                <li><a href="{{ route('admin.nodes.view.allocation', $node->id) }}">Allocation</a></li>
                <li><a href="{{ route('admin.nodes.view.servers', $node->id) }}">Servers</a></li>
            </ul>
        </div>
    </div>
</div>
<div class="row">
    <div class="col-sm-8">
        <div class="row">
            <div class="col-xs-12">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title">Host information</h3>
                    </div>
                    <div class="box-body table-responsive no-padding">
                        <table class="table table-hover">
                            <tr>
                                <td>Daemon Version</td>
                                <td><code data-attr="info-version">Checking…</code> (Latest: <code>{{ $version->getDaemon() }}</code>)</td>
                            </tr>
                            <tr>
                                <td>System Information</td>
                                <td data-attr="info-system">Checking…</td>
                            </tr>
                            <tr>
                                <td>Total CPU Threads</td>
                                <td data-attr="info-cpus">Checking…</td>
                            </tr>
                        </table>
                    </div>
                    <div class="box-footer" role="status" data-attr="info-status"></div>
                </div>
            </div>
            @if ($node->description)
                <div class="col-xs-12">
                    <div class="box box-default">
                        <div class="box-header with-border">
                            Description
                        </div>
                        <div class="box-body table-responsive">
                            <pre>{{ $node->description }}</pre>
                        </div>
                    </div>
                </div>
            @endif
            <div class="col-xs-12">
                <div class="box box-danger">
                    <div class="box-header with-border">
                        <h3 class="box-title">Delete Node</h3>
                    </div>
                    <div class="box-body">
                        <p class="no-margin">Remove all servers from this node before deleting it. Deletion is permanent.</p>
                    </div>
                    <div class="box-footer">
                        <form action="{{ route('admin.nodes.view.delete', $node->id) }}" method="POST">
                            {!! csrf_field() !!}
                            {!! method_field('DELETE') !!}
                            <button type="submit" class="btn btn-danger btn-sm pull-right" {{ ($node->servers_count < 1) ?: 'disabled' }}>Yes, Delete This Node</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="box box-primary">
            <div class="box-header with-border">
                    <h3 class="box-title">Capacity and assignments</h3>
            </div>
            <div class="box-body">
                <div class="row">
                    @if($node->maintenance_mode)
                    <div class="col-sm-12">
                        <div class="info-box bg-orange">
                            <span class="info-box-icon"><i class="ion ion-wrench"></i></span>
                            <div class="info-box-content" style="padding: 23px 10px 0;">
                                <span class="info-box-text">This node is under</span>
                                <span class="info-box-number">Maintenance</span>
                            </div>
                        </div>
                    </div>
                    @endif
                    <div class="col-sm-12">
                        <div class="info-box na-node-capacity" data-level="{{ $stats['disk']['css'] }}">
                            <span class="info-box-icon"><i class="ion ion-ios-folder-outline"></i></span>
                            <div class="info-box-content" style="padding: 15px 10px 0;">
                                <span class="info-box-text">Disk Space Allocated</span>
                                <span class="info-box-number">{{ $stats['disk']['value'] }} / {{ $stats['disk']['max'] }} MiB</span>
                                <div class="progress">
                                    <div class="progress-bar" style="width: {{ $stats['disk']['percent'] }}%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-12">
                        <div class="info-box na-node-capacity" data-level="{{ $stats['memory']['css'] }}">
                            <span class="info-box-icon"><i class="ion ion-ios-barcode-outline"></i></span>
                            <div class="info-box-content" style="padding: 15px 10px 0;">
                                <span class="info-box-text">Memory Allocated</span>
                                <span class="info-box-number">{{ $stats['memory']['value'] }} / {{ $stats['memory']['max'] }} MiB</span>
                                <div class="progress">
                                    <div class="progress-bar" style="width: {{ $stats['memory']['percent'] }}%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-12">
                        <div class="info-box na-node-capacity">
                            <span class="info-box-icon"><i class="ion ion-social-buffer-outline"></i></span>
                            <div class="info-box-content" style="padding: 23px 10px 0;">
                                <span class="info-box-text">Total Servers</span>
                                <span class="info-box-number">{{ $node->servers_count }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
    (function () {
        var timer, loading = false, previous = false, delay = 30000;
        var status = $('[data-attr="info-status"]');
        function refresh() {
            if (document.hidden || loading) return;
            clearTimeout(timer);
            loading = true;
            $.ajax({
                url: @json(route('admin.nodes.system-information', $node->id, false)),
                dataType: 'json',
                timeout: 5000,
            }).done(function (data) {
                var system = data.system || {};
                $('[data-attr="info-version"]').text(data.version || 'Unknown');
                $('[data-attr="info-system"]').text([system.type, system.arch, system.release].filter(Boolean).join(' · ') || 'Unknown');
                $('[data-attr="info-cpus"]').text(Number.isInteger(system.cpus) ? system.cpus : 'Unknown');
                status.text('Updated ' + new Date().toLocaleTimeString());
                previous = true;
                delay = 30000;
            }).fail(function (response) {
                if (!previous) $('[data-attr="info-version"],[data-attr="info-system"],[data-attr="info-cpus"]').text('Unavailable');
                status.text(previous ? 'Host unavailable. Showing the last readings.' : 'Host information is unavailable.');
                var retry = Number(response.getResponseHeader('Retry-After'));
                delay = Math.min(300000, Math.max(delay * 2, retry > 0 ? retry * 1000 : 0));
            }).always(function () {
                loading = false;
                if (!document.hidden) timer = setTimeout(refresh, delay);
            });
        }
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) clearTimeout(timer);
            else if (!loading) timer = setTimeout(refresh, delay);
        });
        refresh();
    })();
    </script>
@endsection
