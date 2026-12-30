@php($prefix = 'group-'.$action.'-'.($group->id ?? 'new'))
<form method="POST" action="{{ route('admin.nodeaevor.groups.change') }}">
    @csrf
    <input type="hidden" name="action" value="{{ $action }}">
    @if($group)
        <input type="hidden" name="group" value="{{ $group->id }}">
    @endif
    @if($action !== 'delete')
        <label for="{{ $prefix }}-name">Group name</label>
        <input id="{{ $prefix }}-name" name="name" maxlength="80" value="{{ $group->name ?? '' }}" class="form-control" required>
        <label for="{{ $prefix }}-members">Member server IDs</label>
        <input id="{{ $prefix }}-members" name="servers" maxlength="2048" class="form-control"
               value="{{ $membership }}" aria-describedby="{{ $prefix }}-hint">
        <p id="{{ $prefix }}-hint" class="help-block">Up to 50 distinct IDs, separated by commas. A blank list leaves the group empty.</p>
    @endif
    <label>
        <input type="checkbox" name="reviewed" value="1" required>
        @if($action === 'delete')
            Delete {{ $group->name }} and its membership list. Keep the servers.
        @elseif($action === 'replace')
            Replace the name and full membership of group #{{ $group->id }}.
        @else
            I reviewed the name and membership.
        @endif
    </label>
    <label for="{{ $prefix }}-password">Current password</label>
    <input id="{{ $prefix }}-password" name="current_password" type="password" autocomplete="current-password" class="form-control" required>
    <button class="btn {{ $action === 'delete' ? 'btn-danger' : 'btn-primary' }}">{{ ['create' => 'Create group', 'replace' => 'Save changes', 'delete' => 'Delete group only'][$action] }}</button>
</form>
