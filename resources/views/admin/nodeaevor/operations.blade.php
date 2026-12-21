@extends('layouts.admin')
@section('title','Administrative operations')
@section('content-header')<h1>Administrative operations <small>Owner-only reviewed batches</small></h1>@endsection
@section('content')
@if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<div class="box"><div class="box-body"><form method="POST" action="{{ route('admin.nodeaevor.operations.change') }}">@csrf
<label for="op-action">Operation</label><select class="form-control" id="op-action" name="action"><option value="suspend">Suspend servers (retain data)</option><option value="revoke_sessions">Revoke tracked customer sessions</option></select>
<label for="op-targets">Exact server or user IDs (1–25, separated by commas)</label><input id="op-targets" class="form-control" name="targets" required maxlength="300">
<label for="op-expiry">Optional server expiration (UTC, not local time)</label><input id="op-expiry" type="datetime-local" class="form-control" name="expiry">
<p class="help-block">Blank schedules dispatch at the next worker poll. Suspension does not delete data. Ownership, node and state are checked at execution; failed or uncertain effects are never retried automatically.</p>
<label><input name="reviewed" type="checkbox" value="1" required> I reviewed every target and authorize these effects.</label>
<label for="op-pw">Current password</label><input id="op-pw" class="form-control" name="current_password" type="password" autocomplete="current-password" required><button class="btn btn-primary">Record batch</button></form></div></div>
<div class="box"><div class="box-header"><h2 class="box-title">Receipts</h2></div><div class="box-body table-responsive"><table class="table"><thead><tr><th>Operation</th><th>Target</th><th>Due (UTC)</th><th>State</th><th>Action</th></tr></thead><tbody>
@foreach($rows as $row)<tr><td>{{ $row->action }}<br><small>{{ $row->id }}</small></td><td>{{ $row->server_id ? 'Server '.$row->server_id : 'User '.$row->target_user_id }}</td><td>{{ gmdate('Y-m-d H:i',$row->due_at) }}</td><td>{{ $row->state }}</td><td>@if($row->state==='scheduled')<form method="POST" action="{{ route('admin.nodeaevor.operations.change') }}">@csrf<input type="hidden" name="action" value="cancel"><input type="hidden" name="operation_id" value="{{ $row->id }}"><label><input name="reviewed" type="checkbox" value="1" required> Cancel reviewed</label><input aria-label="Current password" name="current_password" type="password" autocomplete="current-password" required><button class="btn btn-default">Cancel</button></form>@endif</td></tr>@endforeach
</tbody></table>{{ $rows->links() }}</div></div>
@endsection
