@extends('layouts.admin')
@section('title') Nodes @endsection
@section('content-header')
    <h1>Infrastructure <small>Manage your nodes and capacity</small></h1>
@endsection
@section('content')
<div class="na-ops-header na-fleet-hero">
    <div><h2>Node fleet</h2><p class="text-muted">Configured capacity and daemon connectivity. Launch monitoring for measured resource usage.</p></div>
    <div class="na-ops-actions">
        <a class="btn btn-default" href="{{ route('admin.nodeaevor.workspaces') }}">Workspaces</a>
        @if(config('nodeaevor.stage11.enabled'))<a class="btn btn-default" href="{{ route('nodeaevor.staff.monitoring') }}">Live monitoring</a>@endif
        <a class="btn btn-primary" href="{{ route('admin.nodes.new') }}"><i class="fa fa-plus"></i> Create node</a>
    </div>
</div>
<div class="na-ops-grid na-ops-summary">
    <article><span>Matching nodes</span><strong>{{ $nodes->total() }}</strong></article>
    <article><span>Assigned servers (page)</span><strong>{{ $nodes->sum('servers_count') }}</strong></article>
    <article><span>Configured RAM (page)</span><strong>{{ number_format($nodes->sum('memory')/1024,1) }} <small>GiB</small></strong></article>
    <article><span>Configured disk (page)</span><strong>{{ number_format($nodes->sum('disk')/1024,1) }} <small>GiB</small></strong></article>
</div>
<form action="{{ route('admin.nodes') }}" method="GET" class="na-ops-toolbar">
    <label for="node-filter">Find nodes</label><input id="node-filter" class="form-control" name="filter[name]" value="{{ request()->input('filter.name') }}" placeholder="Node name">
    <button class="btn btn-default" type="submit">Search</button><a href="{{ route('admin.nodes') }}" class="btn btn-default">Reset</a>
    <button class="btn btn-default" type="button" id="na-node-refresh">Check connectivity</button>
    <label><input type="checkbox" id="na-node-live" checked> Live connectivity</label>
    <span id="na-node-refresh-state" class="text-muted" role="status"></span>
</form>
<div class="na-fleet-filters" role="group" aria-label="Filter current page by connectivity" hidden>
    <button type="button" data-fleet-filter="all" aria-pressed="true">All nodes</button>
    <button type="button" data-fleet-filter="ok" aria-pressed="false">Reachable</button>
    <button type="button" data-fleet-filter="other" aria-pressed="false">Needs a check</button>
    <span id="na-fleet-visible" aria-live="polite"></span>
</div>
<div class="na-ops-grid na-node-grid">
@forelse($nodes as $node)
    <article class="na-node-card" data-node-health="{{ route('admin.nodes.system-information', $node->id, false) }}">
        <div class="na-node-title"><span class="na-node-icon"><i class="fa fa-server"></i></span><div><h3><a href="{{ route('admin.nodes.view',$node->id) }}">{{ $node->name }}</a></h3><span class="text-muted">{{ $node->location->short }} · Node #{{ $node->id }}</span></div><span class="na-node-state" data-health-state="unknown">Checking</span></div>
        <p class="na-node-meta"><span>{{ $node->maintenance_mode ? 'Maintenance' : 'Normal mode' }}</span><span>{{ $node->scheme === 'https' ? 'HTTPS' : 'HTTP' }}</span><span>{{ $node->public ? 'Public' : 'Private' }}</span></p>
        <p data-node-system class="text-muted">Daemon inventory not checked</p>
        <div class="na-measured" data-node-metrics>
            @foreach(['cpu'=>'CPU','memory'=>'Host RAM','filesystem'=>'Data disk'] as $metric=>$label)
            <div><small>{{ $label }}</small><strong data-metric="{{ $metric }}">—</strong><meter min="0" max="100" value="0" data-metric-meter="{{ $metric }}" hidden></meter></div>
            @endforeach
        </div><p data-metric-time class="text-muted">Measured telemetry unavailable</p>
        @foreach(['memory'=>'RAM','disk'=>'Disk'] as $field=>$label)
            @php($allocated=(int)$node->{'reserved_'.$field})
            @php($max=(int)$node->{$field})
            <div class="na-capacity"><span>{{ $label }} reserved <strong>{{ number_format($allocated/1024,1) }} / {{ number_format($max/1024,1) }} GiB</strong></span><meter min="0" max="{{ max(1,$max) }}" value="{{ min($allocated,max(1,$max)) }}">{{ $allocated }}</meter></div>
        @endforeach
        <p class="text-muted">{{ $node->servers_count }} assigned servers · reserved capacity, not live OS utilization</p>
        <div class="na-ops-actions">
            <a class="btn btn-primary" href="{{ route('admin.nodes.view',$node->id) }}">Manage</a>
            <a class="btn btn-default" href="{{ route('admin.nodes.view.servers',$node->id) }}">Servers</a>
            <a class="btn btn-default" href="{{ route('admin.nodes.view.allocation',$node->id) }}">Ports</a>
            @if(config('nodeaevor.stage11.enabled'))<a class="btn btn-default" href="{{ route('nodeaevor.staff.monitoring.detail',$node->id) }}">Metrics</a>@endif
        </div>
    </article>
@empty
    <article class="na-node-card"><h3>No matching nodes</h3><p>Create a node or change the search filter.</p><a class="btn btn-primary" href="{{ route('admin.nodes.new') }}">Create node</a></article>
@endforelse
</div>
<p id="na-fleet-empty" hidden>No nodes match this connectivity filter.</p>
<div>{{ $nodes->withQueryString()->links() }}</div>
@endsection
@section('footer-scripts')
    @parent
    <script defer src="/nodeaevor/node-fleet.js?v=3"></script>
@endsection
