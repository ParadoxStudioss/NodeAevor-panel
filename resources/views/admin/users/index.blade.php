@extends('layouts.admin')
@section('title', 'Users')
@section('content-header')
    <h1>Users<small>Review accounts, access and server ownership.</small></h1>
    <a href="{{ route('admin.users.new') }}" class="btn btn-primary"><i class="fa fa-plus" aria-hidden="true"></i> Create user</a>
@endsection
@section('content')
@include('admin.partials.directory-search', ['index' => 'admin.users', 'hint' => 'Search by email', 'field' => 'email', 'total' => $users->total()])
@if($users->isEmpty())
    <p class="na-directory-empty">No users found.</p>
@else
<div class="na-directory">
    <table class="table" aria-label="Users" role="table">
        <thead role="rowgroup">
            <tr role="row">@foreach(['Account', 'Username', 'Two-factor', 'Owned servers', 'Subuser on'] as $column)<th role="columnheader" scope="col">{{ $column }}</th>@endforeach</tr>
        </thead>
        <tbody role="rowgroup">
            @foreach($users as $user)
                <tr role="row">
                    <td role="cell">
                        <a href="{{ route('admin.users.view', $user->id) }}">{{ $user->name_first }} {{ $user->name_last }} · #{{ $user->id }}</a>
                        <small>{{ $user->email }}</small>
                    </td>
                    <td role="cell" data-label="Username"><div>{{ $user->username }} @if($user->root_admin)<small>Administrator</small>@endif</div></td>
                    <td role="cell" data-label="Two-factor"><span><i class="fa {{ $user->use_totp ? 'fa-lock' : 'fa-unlock-alt' }}" aria-hidden="true"></i> {{ $user->use_totp ? 'Enabled' : 'Off' }}</span></td>
                    <td role="cell" data-label="Owned servers"><a href="{{ route('admin.servers', ['filter[owner_id]' => $user->id]) }}" aria-label="View servers owned by {{ $user->username }}">{{ number_format($user->servers_count) }}</a></td>
                    <td role="cell" data-label="Subuser on">{{ number_format($user->subuser_of_count) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
{{ $users->withQueryString()->links() }}
@endsection
