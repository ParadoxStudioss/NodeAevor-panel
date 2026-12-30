@extends('layouts.admin')
@section('title','Settings history')
@section('content-header')<h1>Settings history</h1>@endsection
@section('owner-desk', 'na-owner')
@section('content')
@if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
<p>Audit records contain setting names and supported non-secret rollback values only. Authentication settings, SMTP credentials, CAPTCHA secrets and allocation changes cannot be rolled back here. A later change to a supported setting prevents stale rollback.</p>
<div class="box"><div class="box-body table-responsive" tabindex="0" role="region" aria-label="Settings history"><table class="table"><thead><tr><th>Event</th><th>Actor</th><th>Operation</th><th>Keys / correlation</th><th>Timestamp</th><th>Supported rollback</th></tr></thead><tbody>
@forelse($events as $event)<tr><td>{{ $event->id }}</td><td>{{ $event->actor_id }}</td><td>{{ $event->operation }}</td><td>{{ $event->changed_keys }}<br><code>{{ $event->correlation_id }}</code></td><td>{{ $event->created_at }}</td><td>@if(json_decode($event->before_values,true))<details><summary>Review safe fields</summary><pre>{{ $event->before_values }}</pre><form method="POST" action="{{ route('admin.nodeaevor.settings-history.rollback') }}">@csrf<input type="hidden" name="event" value="{{ $event->id }}"><label for="pw-{{ $event->id }}">Current password</label><input id="pw-{{ $event->id }}" type="password" name="current_password" required class="form-control" autocomplete="current-password"><button class="btn btn-warning">Restore safe fields</button></form></details>@else No supported fields @endif</td></tr>@empty<tr><td colspan="6">No settings changes recorded.</td></tr>@endforelse
</tbody></table>{{ $events->links() }}</div></div>
@endsection
