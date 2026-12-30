@extends('layouts.admin')
@section('title', 'Server groups')
@section('owner-desk', 'na-owner')
@section('content-header')
    <h1>Server groups <small>{{ $groups->total() }} total</small></h1>
@endsection
@section('content')
    <p>Organize the fleet without changing access, ownership, backups, allocations or node placement.</p>
    <div class="na-provision-grid">
        <section class="box">
            <div class="box-header"><h2 class="box-title">New group</h2></div>
            <div class="box-body">
                @include('partials.nodeaevor.group-form', ['action' => 'create', 'group' => null, 'membership' => ''])
            </div>
        </section>
        <section aria-label="Current groups">
            @forelse($groups as $group)
                @php($servers = $members->get($group->id, collect()))
                <article class="box">
                    <div class="box-header">
                        <h2 class="box-title">{{ $group->name }} <small>#{{ $group->id }}</small></h2>
                    </div>
                    <div class="box-body">
                        @if($servers->isNotEmpty())
                            <table class="table" aria-label="Servers in {{ $group->name }}">
                                <thead><tr><th scope="col">Server</th><th scope="col">ID</th><th scope="col">Node</th></tr></thead>
                                <tbody>
                                    @foreach($servers as $server)
                                        <tr><th scope="row">{{ $server->name }}</th><td>#{{ $server->id }}</td><td>#{{ $server->node_id }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <p>No member servers.</p>
                        @endif
                        <details>
                            <summary>Edit name and membership</summary>
                            @include('partials.nodeaevor.group-form', ['action' => 'replace', 'membership' => $servers->pluck('id')->implode(', ')])
                        </details>
                        <details>
                            <summary>Delete group</summary>
                            @include('partials.nodeaevor.group-form', ['action' => 'delete'])
                        </details>
                    </div>
                </article>
            @empty
                <p class="na-blank">No groups on this page. Start with a name and add member servers when ready.</p>
            @endforelse
            {{ $groups->links() }}
            <a href="{{ route('admin.nodeaevor.infrastructure') }}">View infrastructure</a>
        </section>
    </div>
@endsection
