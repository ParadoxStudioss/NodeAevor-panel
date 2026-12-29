@extends('layouts.standalone')
@section('title', 'Infrastructure topology')
@section('workspace')
<main class="na-work-page" id="workspace">
<header class="na-page-banner">
    <h1>Infrastructure topology</h1>
    <p>Capacity includes assigned servers and pending transfers. It excludes measured host usage.</p>
    <nav class="na-staff-links" aria-label="Related workspaces">
        @if(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled())
            <a href="{{ route('nodeaevor.staff.incidents') }}">Incident history</a>
        @endif
        @if(config('nodeaevor.stage11.enabled'))
            <a href="{{ route('nodeaevor.staff.monitoring') }}">Node monitoring</a>
        @endif
        <a href="/">Customer workspace</a>
        @if($owner)
            <a href="{{ route('admin.index') }}">Administration</a>
        @endif
    </nav>
</header>
<form method="GET" class="na-staff-filters">
    <div><label for="search">Node name</label><input id="search" class="form-control" name="search" maxlength="80" value="{{ $v['search']??'' }}"></div>
    <div><label for="location">Location ID (optional)</label><input id="location" class="form-control" type="number" min="1" name="location" value="{{ $v['location']??'' }}"></div>
    <div>
        <label for="state">Maintenance</label>
        <select name="state" id="state" class="form-control">
            <option value="">All</option>
            <option value="available" @selected(($v['state']??'')==='available')>Not in maintenance</option>
            <option value="maintenance" @selected(($v['state']??'')==='maintenance')>In maintenance</option>
        </select>
    </div>
    <button class="btn btn-primary">Filter</button>
</form>
<div class="table-responsive" role="region" aria-label="Node capacity" tabindex="0">
    <table class="table">
        <caption>{{ $nodes->total() }} permitted nodes</caption>
        <thead><tr><th>Location</th><th>Node</th><th>Servers / incoming</th><th>RAM (MiB)</th><th>Disk (MiB)</th><th>Free / total ports</th><th>Maintenance</th></tr></thead>
        <tbody>
        @forelse($nodes as $node)
            @php($usage=$capacity->get($node->id))
            @php($pending=$inbound->get($node->id))
            @php($network=$ports->get($node->id))
            <tr>
                <td>{{ $node->location }} (#{{ $node->location_id }})</td>
                <td>
                    @if($owner)
                        <a href="{{ route('admin.nodes.view',$node->id) }}">{{ $node->name }}</a>
                    @else
                        {{ $node->name }}
                    @endif
                    (#{{ $node->id }})
                </td>
                <td>{{ $usage->servers??0 }} / {{ $pending->transfers??0 }}</td>
                @foreach(['memory','disk'] as $field)
                    <td>
                        {{ number_format(($usage->{$field}??0)+($pending->{$field}??0)) }} / {{ number_format($node->{$field}) }}
                        <small>Overcommit {{ $node->{$field.'_overallocate'} }}%</small>
                        @if($field==='disk' && ($usage->unbounded??0)+($pending->unbounded??0)>0)
                            <small>Unbounded allocations present</small>
                        @endif
                    </td>
                @endforeach
                <td>{{ $network->free??0 }} / {{ $network->total??0 }}</td>
                <td>{{ $node->maintenance_mode?'In maintenance':'Off' }}</td>
            </tr>
        @empty
            <tr><td colspan="7">No permitted matching nodes.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $nodes->links() }}
@if($owner)
@if(config('nodeaevor.stage10.groups'))<p><a href="{{ route('admin.nodeaevor.groups') }}">Manage server groups</a></p>@endif @if(config('nodeaevor.stage10.enrollment'))<h2>Single-use node enrollment</h2><form method="POST" action="{{ route('admin.nodeaevor.infrastructure.enrollment') }}">@csrf<label for="enroll-node">Node ID</label><input id="enroll-node" name="node" type="number" min="1" class="form-control" required><label for="enroll-password">Current password</label><input id="enroll-password" name="current_password" type="password" class="form-control" required><button name="action" value="issue" class="btn btn-primary">Issue token</button><button name="action" value="revoke" class="btn btn-default">Revoke outstanding tokens</button></form>@endif
<h2>Evacuation dry run</h2><p>Preview at most 50 servers and 10,000 free destination ports. No mutation or reservation is performed.</p><form method="POST" action="{{ route('admin.nodeaevor.infrastructure.preview') }}">@csrf<label for="source">Source node ID</label><input class="form-control" type="number" min="1" name="source" id="source" required><label for="target">Destination node ID</label><input class="form-control" type="number" min="1" name="target" id="target" required><button class="btn btn-primary">Review evacuation</button></form>
@if(\Pterodactyl\Services\NodeAevor\Stage10\FleetExecution::enabled())<h2>Fleet queue</h2><p>Only one correlated fleet transfer at a time. Cancel undispatched entries only; uncertain entries require reconciliation.</p><div class="table-responsive"><table class="table"><thead><tr><th>Batch</th><th>Server</th><th>Nodes</th><th>Transfer</th><th>State</th></tr></thead><tbody>@foreach($fleet as $entry)<tr><td>{{ $entry->batch }}@if(in_array($entry->state,['queued','claimed']) && !$entry->transfer_id)<form method="POST" action="{{ route('admin.nodeaevor.infrastructure.cancel') }}">@csrf<input type="hidden" name="batch" value="{{ $entry->batch }}"><button class="btn btn-default btn-xs">Cancel undispatched batch entries</button></form>@endif</td><td>{{ $entry->server_id }}</td><td>{{ $entry->source_node }} → {{ $entry->target_node }}</td><td>{{ $entry->transfer_id ?? 'Not reserved' }}</td><td>{{ $entry->state }}</td></tr>@endforeach</tbody></table></div>@endif
<h2>Transfer event timeline</h2><div class="table-responsive"><table class="table"><thead><tr><th>Time</th><th>Transfer</th><th>Server</th><th>Source → target</th><th>Event</th></tr></thead><tbody>@forelse($events as $event)<tr><td>{{ $event->created_at }}</td><td>{{ $event->transfer_id }}</td><td>{{ $event->server_id }}</td><td>{{ $event->source_node }} → {{ $event->target_node }}</td><td>{{ str_replace('_',' ',$event->event) }}</td></tr>@empty<tr><td colspan="5">No recorded events available.</td></tr>@endforelse</tbody></table></div>@endif
</main>
@endsection
