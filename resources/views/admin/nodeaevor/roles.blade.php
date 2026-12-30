@extends('layouts.admin')
@section('title') Role workspace @endsection
@section('content-header')
    <h1>Roles and permissions</h1>
@endsection
@section('owner-desk', 'na-owner')
@section('content')
@include('partials.nodeaevor.desk-index', ['sections' => ['legacy' => 'Legacy access', 'preview' => 'Check access', 'new' => 'Create role', 'events' => 'History']])
<script type="application/json" id="na-permission-catalog">@json($catalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
<div class="box box-primary"><div class="box-body">
    <p>Custom roles are stored and evaluated independently. Existing administrators and customer subusers retain their current permissions. Only the dedicated staff inspection endpoints can use these roles, when explicitly enabled.</p>
    <p>All changes require MFA, a tracked login less than ten minutes old, and your current password. Sign in again before making sensitive changes.</p>
    @if(session('status')) <p role="status">{{ session('status') }}</p> @endif
    @if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
    <details><summary>Permission catalog and starter templates</summary>
        <p>Grant fields: <code>action</code>, <code>scope</code>, <code>expires_at</code> (Unix seconds or null), <code>delegable</code> (boolean). A global scope is <code>{"global":true}</code>; use target IDs for narrower scopes. File permissions require a server and canonical path. Customer group scopes are {{ $customerGroupsEnabled ? 'enabled for supported scoped endpoints' : 'disabled' }}. They follow the current server owner, not infrastructure server groups.</p>
        <pre>{{ json_encode($templates, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre>
        <div class="table-responsive"><table class="table table-condensed"><thead><tr><th>Action</th><th>Scope fields</th><th>Owner only</th></tr></thead><tbody>
        @foreach($catalog as $action => $spec)<tr><td>{{ $action }}</td><td>{{ implode(', ', $spec['scope']) ?: 'Global' }}</td><td>{{ $spec['owner_only'] ? 'Yes' : 'No' }}</td></tr>@endforeach
        </tbody></table></div>
    </details>
</div></div>
<div class="box box-primary"><div class="box-header"><h2 class="box-title" id="desk-legacy" tabindex="-1">Legacy administrator migration review</h2></div><div class="box-body">
<p>Accounts below still have the upstream administrator bypass. Do not remove it until their intended scoped roles and required actions have been reviewed. The designated owner must retain protected access. This inventory does not make changes and is limited to 200 administrators.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Account</th><th>MFA</th><th>Migration state</th></tr></thead><tbody>
@foreach($legacyAdmins as $admin)<tr><td>{{ $admin->username }} (#{{ $admin->id }})</td><td>{{ $admin->use_totp?'Enabled':'Required before role assignment' }}</td><td>{{ (int)$admin->id === (int)Auth::id()?'Designated owner — retain':'Legacy bypass — review required' }}</td></tr>@endforeach
</tbody></table></div></div></div>
<div class="box box-primary"><div class="box-header"><h2 class="box-title" id="desk-preview" tabindex="-1">Effective permission preview</h2></div><div class="box-body">
    <p>Evaluate a current account and real server against the custom role policy. This is a read-only simulation, not an access grant, and legacy administrator permissions still apply independently.</p>
    <form method="post" action="{{ route('admin.nodeaevor.roles.preview') }}">@csrf
        <div class="na-desk-query">
        <div><label for="preview-user">Account ID</label><input id="preview-user" name="user_id" class="form-control" type="number" min="1" required value="{{ $preview['user_id'] ?? '' }}">
        </div><div><label for="preview-server">Server ID</label><input id="preview-server" name="server_id" class="form-control" type="number" min="1" required value="{{ $preview['server_id'] ?? '' }}">
        </div><div><label for="preview-action">Server action</label><select id="preview-action" name="action" class="form-control">
            @foreach($catalog as $action => $spec) @if($spec['required'] === ['server_id']) <option value="{{ $action }}" @if(($preview['action'] ?? '') === $action) selected @endif>{{ $action }}</option> @endif @endforeach
        </select></div><button class="btn btn-primary" type="submit">Evaluate</button>
        </div>
    </form>
    @isset($preview)<p role="status">Custom policy: <strong>{{ $preview['decision']['allowed'] ? 'Allowed' : 'Denied' }}</strong> · {{ $preview['decision']['reason'] }}. Legacy administrator: {{ $preview['legacy_admin'] ? 'Yes' : 'No' }}. This does not predict every legacy route.</p>@endisset
</div></div>
@if($customerGroupsEnabled)
<div class="box box-primary"><div class="box-header"><h2 class="box-title">Customer groups</h2></div><div class="box-body">
    <p>One group per customer. Group reassignment changes effective scoped access and invalidates issued staff credentials. The lists below are bounded to 200 records each.</p>
    <ul>@foreach($customerGroups as $group)<li>{{ $group->id }} · {{ $group->name }}</li>@endforeach</ul>
    <ul>@foreach($customerMembers as $member)<li>Account {{ $member->user_id }} → Group {{ $member->group_id }}</li>@endforeach</ul>
    <form method="post" action="{{ route('admin.nodeaevor.roles.groups') }}">@csrf
        <input type="hidden" name="operation" value="create">
        <label for="group-name">Group name</label><input id="group-name" name="name" class="form-control" maxlength="80" required>
        <label for="group-create-password">Current password</label><input id="group-create-password" name="current_password" type="password" autocomplete="current-password" class="form-control" required>
        <label><input name="reviewed" type="checkbox" value="1" required> I reviewed this change</label><button class="btn btn-primary" type="submit">Create group</button>
    </form><hr>
    <form method="post" action="{{ route('admin.nodeaevor.roles.groups') }}">@csrf
        <label for="group-account">Customer account ID</label><input id="group-account" name="user_id" type="number" min="1" class="form-control" required>
        <label for="group-before">Current group ID (blank if unassigned)</label><input id="group-before" name="expected_group" type="number" min="1" class="form-control">
        <label for="group-after">New group ID (assign only)</label><input id="group-after" name="group_id" type="number" min="1" class="form-control">
        <label for="group-edit-password">Current password</label><input id="group-edit-password" name="current_password" type="password" autocomplete="current-password" class="form-control" required>
        <label><input name="reviewed" type="checkbox" value="1" required> I reviewed the access impact</label><button name="operation" value="assign" class="btn btn-primary" type="submit">Assign</button><button name="operation" value="remove" class="btn btn-warning" type="submit">Remove membership</button>
    </form>
</div></div>
@endif
<div class="box box-primary"><div class="box-header"><h2 class="box-title" id="desk-new" tabindex="-1">Create custom role</h2></div><div class="box-body">
    <form method="post" action="{{ route('admin.nodeaevor.roles.change') }}">@csrf
        <input type="hidden" name="operation" value="create">
        <label for="new-name">Name</label><input id="new-name" class="form-control" name="name" required maxlength="80">
        <label for="new-description">Description</label><input id="new-description" class="form-control" name="description" maxlength="240">
        <label for="new-color">Color</label><input id="new-color" class="form-control" type="color" name="color" value="#5484EA">
        <label for="new-grants">Grant list (JSON)</label><textarea id="new-grants" class="form-control" rows="6" name="grants" data-na-grant-editor required>[]</textarea>
        <label for="new-password">Current password</label><input id="new-password" class="form-control" type="password" name="current_password" autocomplete="current-password" required>
        <button class="btn btn-primary" type="submit">Create role</button>
    </form>
</div></div>
@forelse($roles as $role)
<div class="box box-primary"><div class="box-header"><h2 class="box-title">{{ $role->name }} · Revision {{ $role->revision }}</h2></div><div class="box-body">
    <p>{{ $role->description }}</p>
    <details><summary>Edit role and permissions</summary>
        <form method="post" action="{{ route('admin.nodeaevor.roles.change') }}">@csrf
            <input type="hidden" name="operation" value="update"><input type="hidden" name="role_id" value="{{ $role->id }}"><input type="hidden" name="revision" value="{{ $role->revision }}">
            <label for="name-{{ $role->id }}">Name</label><input id="name-{{ $role->id }}" class="form-control" name="name" required maxlength="80" value="{{ $role->name }}">
            <label for="desc-{{ $role->id }}">Description</label><input id="desc-{{ $role->id }}" class="form-control" name="description" maxlength="240" value="{{ $role->description }}">
            <label for="color-{{ $role->id }}">Color</label><input id="color-{{ $role->id }}" class="form-control" name="color" type="color" value="{{ $role->color }}">
            <label for="grants-{{ $role->id }}">Grant list</label><textarea id="grants-{{ $role->id }}" class="form-control" name="grants" data-na-grant-editor rows="7" required>{{ json_encode(json_decode($role->grants,true), JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</textarea>
            <p>Saving replaces the entire grant list. Review changes carefully.</p>
            <label for="pw-{{ $role->id }}">Current password</label><input id="pw-{{ $role->id }}" class="form-control" name="current_password" type="password" autocomplete="current-password" required>
            <button type="submit" class="btn btn-primary">Save revised role</button>
        </form>
    </details>
    <details><summary>Memberships</summary>
        <ul>@foreach($memberships->where('role_id',$role->id) as $member)<li>Account {{ $member->user_id }} · {{ $member->expires_at ? gmdate('Y-m-d H:i:s', $member->expires_at).' UTC' : 'No expiry' }}</li>@endforeach</ul>
        <p>Only non-administrator accounts with MFA enabled can receive draft staff roles. This view lists at most 200 assignments; an omitted account does not prove it has no role.</p>
        <form method="post" action="{{ route('admin.nodeaevor.roles.change') }}">@csrf
            <input type="hidden" name="role_id" value="{{ $role->id }}"><input type="hidden" name="revision" value="{{ $role->revision }}">
            <label for="member-{{ $role->id }}">Account ID</label><input id="member-{{ $role->id }}" class="form-control" name="user_id" type="number" min="1" required>
            <label for="duration-{{ $role->id }}">Expiry in minutes (optional)</label><input id="duration-{{ $role->id }}" class="form-control" name="duration_minutes" type="number" min="1" max="43200">
            <label for="member-pw-{{ $role->id }}">Current password</label><input id="member-pw-{{ $role->id }}" class="form-control" name="current_password" type="password" autocomplete="current-password" required>
            <button type="submit" name="operation" value="assign" class="btn btn-primary">Assign</button><button type="submit" name="operation" value="revoke" class="btn btn-warning">Revoke assignment</button>
        </form>
    </details>
    <details><summary>Clone or delete role</summary>
        <form method="post" action="{{ route('admin.nodeaevor.roles.change') }}">@csrf
            <input type="hidden" name="role_id" value="{{ $role->id }}"><input type="hidden" name="revision" value="{{ $role->revision }}">
            <label for="clone-name-{{ $role->id }}">New name (clone only)</label><input id="clone-name-{{ $role->id }}" class="form-control" name="name" maxlength="80">
            <label for="danger-pw-{{ $role->id }}">Current password</label><input id="danger-pw-{{ $role->id }}" class="form-control" name="current_password" type="password" autocomplete="current-password" required>
            <p>Cloning copies grants, not assignments. Deletion is permanent and requires all assignments to be revoked first.</p>
            <button type="submit" name="operation" value="clone" class="btn btn-default">Clone role</button><button type="submit" name="operation" value="delete" class="btn btn-danger">Delete unassigned role</button>
        </form>
    </details>
</div></div>
@empty <p>No custom roles yet.</p> @endforelse
{{ $roles->links() }}
<div class="box box-primary"><div class="box-header"><h2 class="box-title" id="desk-events" tabindex="-1">Recent role history</h2></div><div class="box-body table-responsive">
    <p><a href="{{ route('admin.nodeaevor.roles.audit') }}">Export first 500 events as JSON</a>. Use the returned next_after cursor for subsequent pages.</p>
    <table class="table"><thead><tr><th>Time (UTC)</th><th>Actor ID</th><th>Role ID</th><th>Action</th><th>Correlation</th></tr></thead><tbody>
    @foreach($events as $event)<tr><td>{{ gmdate('Y-m-d H:i:s', $event->occurred_at) }}</td><td>{{ $event->actor_id }}</td><td>{{ $event->role_id }}</td><td>{{ $event->action }}</td><td>{{ $event->correlation_id }}</td></tr>@endforeach
    </tbody></table>
</div></div>
@endsection

@section('footer-scripts')
    @parent
    <script defer src="/nodeaevor/grant-builder.js?v=1"></script>
@endsection
