@extends('layouts.standalone')
@section('title', 'Staff overview')
@section('workspace')
<main class="na-work-page" id="workspace">
<header class="na-page-banner"><h1>Staff overview</h1>@if(config('nodeaevor.stage11.enabled'))<p><a href="{{ route('nodeaevor.staff.monitoring') }}">Live node monitoring</a></p>@endif<p>View the servers covered by your current permissions.</p><p><a href="/">Customer workspace</a>@if(config('nodeaevor.stage10.topology')) · <a href="{{ route('nodeaevor.staff.infrastructure') }}">Infrastructure topology</a>@endif</p></header>
<form method="GET" class="na-staff-filters"><div><label for="search">Search permitted servers</label><input class="form-control" id="search" name="search" maxlength="100" value="{{ $search }}"></div><div><label for="state">Lifecycle state</label><select class="form-control" id="state" name="state"><option value="">All permitted states</option>@foreach($states as $option)<option value="{{ $option }}" @if($state===$option) selected @endif>{{ str_replace('_',' ',$option) }}</option>@endforeach</select></div><button class="btn btn-primary">Filter</button></form>
<h2>{{ $servers->total() }} matching servers</h2><table class="table table-striped"><thead><tr><th>ID</th><th>Name</th><th>Lifecycle state</th></tr></thead><tbody>@forelse($servers as $server)<tr><td>{{ $server->id }}</td><td>{{ $server->name }}</td><td>{{ $server->status ?? 'Installed / state unknown' }}</td></tr>@empty<tr><td colspan="3">No permitted matching servers.</td></tr>@endforelse</tbody></table>{{ $servers->links() }}</main>
@endsection
