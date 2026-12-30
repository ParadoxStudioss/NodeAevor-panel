@extends('layouts.admin')
@section('title','Staff accounts')
@section('content-header')<h1>Staff accounts <small>Owner workspace</small></h1>@endsection
@section('owner-desk', 'na-owner')
@section('content')
@if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<div class="box"><div class="box-body">
<p>Review role memberships and MFA readiness. Offboarding removes only custom staff roles and scoped staff credentials; it does not delete the customer account, files, legacy customer permissions, or servers.</p>
<form method="GET" role="search" class="na-desk-query"><div><label for="staff-search">Username</label><input id="staff-search" name="search" value="{{ $search }}" class="form-control" maxlength="80"></div><div><label for="staff-filter">Accounts</label><select name="filter" id="staff-filter" class="form-control"><option value="staff" @if($filter==='staff') selected @endif>Assigned staff</option><option value="all" @if($filter==='all') selected @endif>All non-root accounts</option></select></div><button class="btn btn-primary">Filter</button>
@if($search !== '' || $filter !== 'staff')<a class="btn btn-default" href="{{ route('admin.nodeaevor.staff-accounts') }}">Reset</a>@endif
</form></div></div>
@forelse($users as $user)
<div class="box"><div class="box-header"><h2 class="box-title">{{ $user->username }} (#{{ $user->id }})</h2></div><div class="box-body"><p>MFA: {{ $user->use_totp?'Enabled':'Not enabled' }}</p>
@forelse($byUser->get($user->id,collect()) as $role)<p>{{ $role->name }} · Revision {{ $role->revision }} · {{ $role->expires_at===null?'No expiry':((int)$role->expires_at<=time()?'Expired':gmdate('Y-m-d H:i',(int)$role->expires_at).' UTC') }}</p>@empty<p>No staff roles assigned.</p>@endforelse
@if(isset($reviews[$user->id]))<details><summary>Review offboarding</summary><form method="POST" action="{{ route('admin.nodeaevor.staff-accounts.offboard') }}">@csrf<input type="hidden" name="user_id" value="{{ $user->id }}"><input type="hidden" name="review" value="{{ $reviews[$user->id] }}"><label><input type="checkbox" name="reviewed" value="1" required> Revoke all custom staff roles and scoped credentials for this account.</label><label for="staff-pw-{{ $user->id }}">Current password</label><input id="staff-pw-{{ $user->id }}" class="form-control" type="password" name="current_password" required autocomplete="current-password"><button class="btn btn-danger">Offboard staff account</button></form></details>@endif
</div></div>@empty<p class="na-blank">No accounts match this filter. Choose all non-root accounts to include customers without staff roles.</p>@endforelse
{{ $users->links() }}
<a href="{{ route('admin.nodeaevor.roles') }}">Manage role assignments</a>
@endsection
