@extends('layouts.standalone')
@section('title', 'Staff overview')
@section('workspace')
<main class="na-work-page" id="workspace">
    <header class="na-page-banner">
        <h1>Server directory</h1>
        <p>Only servers in your scope appear here. Installation state doesn’t indicate whether a server is running.</p>
    </header>
    <form method="GET" class="na-staff-filters" role="search">
        <div>
            <label for="search">Server name</label>
            <input class="form-control" type="search" id="search" name="search" maxlength="100" value="{{ $search }}">
        </div>
        <div>
            <label for="state">Lifecycle state</label>
            <select class="form-control" id="state" name="state">
                <option value="">All states</option>
                @foreach($states as $option)
                    <option value="{{ $option }}" @selected($state === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-primary">Filter</button>
        @if($search !== '' || $state !== '')
            <a class="btn btn-default" href="{{ route('nodeaevor.staff.overview') }}">Clear filters</a>
        @endif
    </form>
    <h2 id="directory-count">{{ $servers->total() }} {{ Str::plural('server', $servers->total()) }}</h2>
    @if($servers->isEmpty())
        <p class="na-staff-note">{{ $search !== '' || $state !== '' ? 'No matches. Try another name or clear the filters.' : 'No servers are visible in your current scope.' }}</p>
    @else
        <table class="table na-directory" aria-labelledby="directory-count">
            <thead><tr><th scope="col">Server</th><th scope="col">ID</th><th scope="col">Lifecycle</th></tr></thead>
            <tbody>
                @foreach($servers as $server)
                    <tr>
                        <th scope="row">{{ $server->name }}</th>
                        <td>#{{ $server->id }}</td>
                        <td><span class="na-state">{{ ucfirst(str_replace('_', ' ', $server->status ?? 'installed')) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    {{ $servers->links() }}
</main>
@endsection
