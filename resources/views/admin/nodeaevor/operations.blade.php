@extends('layouts.admin')
@section('title','Administrative operations')
@section('content-header')
    <h1>Operations<small>Owner access only</small></h1>
@endsection
@section('content')
<link rel="stylesheet" href="/nodeaevor/desk-tools.css?v=1">
<script defer src="/nodeaevor/desk-tools.js?v=1"></script>
<div class="na-tools">
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    <form class="na-operation" method="POST" action="{{ route('admin.nodeaevor.operations.change') }}">
        @csrf
        <section class="box">
            <h2>New batch</h2>
            <label for="op-action">Operation</label>
            <select class="form-control" id="op-action" name="action">
                <option value="suspend">Suspend servers</option>
                <option value="revoke_sessions">Revoke tracked customer sessions</option>
            </select>
            <label for="op-targets" id="na-target-label">Server or user IDs</label>
            <input id="op-targets" class="form-control" name="targets" required maxlength="300" aria-describedby="na-target-help na-target-status">
            <p class="text-muted" id="na-target-help">Enter 1 to 25 unique IDs separated by commas or spaces.</p>
            <div id="na-schedule">
                <label for="op-expiry">Suspend at (UTC, optional)</label>
                <input id="op-expiry" type="datetime-local" class="form-control" name="expiry" aria-describedby="na-schedule-help">
                <p id="na-schedule-help" class="text-muted">Choose a future time within 366 days or leave blank for the next worker poll.</p>
            </div>
            <noscript>Use server IDs for suspension. Use user IDs and leave the time blank for session revocation.</noscript>
        </section>
        <section class="box">
            <h2>Review and authorize</h2>
            <p id="na-target-status" role="status"></p>
            <p id="na-effect"></p>
            <p class="text-muted">The worker checks eligibility at execution. Check each receipt for the outcome.</p>
            <label class="na-review"><input name="reviewed" type="checkbox" value="1" required> I reviewed every target and authorize this operation.</label>
            <label for="op-pw">Current password</label>
            <input id="op-pw" class="form-control" name="current_password" type="password" autocomplete="current-password" required>
            <button class="btn btn-primary" type="submit">Record batch</button>
        </section>
    </form>
    <section class="box">
        <div class="na-tools-head"><h2>Receipts</h2></div>
        @if($rows->isEmpty())
            <p class="na-no-match">No batches recorded. Each target will have its own receipt.</p>
        @else
            <div class="table-responsive" role="region" aria-label="Operation receipts" tabindex="0">
                <table class="table">
                    <thead><tr><th scope="col">Operation</th><th scope="col">Target</th><th scope="col">Due (UTC)</th><th scope="col">State</th><th scope="col">Action</th></tr></thead>
                    <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td>
                                {{ ['suspend' => 'Suspend server', 'revoke_sessions' => 'Revoke sessions'][$row->action] ?? $row->action }}
                                <small class="na-receipt">{{ $row->id }}</small>
                            </td>
                            <td>{{ $row->server_id ? 'Server ' . $row->server_id : 'User ' . $row->target_user_id }}</td>
                            <td>{{ gmdate('Y-m-d H:i', $row->due_at) }}</td>
                            <td>{{ $row->state }}</td>
                            <td>
                                @if($row->state === 'scheduled')
                                    <details class="na-cancel">
                                        <summary>Cancel operation</summary>
                                        <form method="POST" action="{{ route('admin.nodeaevor.operations.change') }}">
                                            @csrf
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="operation_id" value="{{ $row->id }}">
                                            <label class="na-review"><input name="reviewed" type="checkbox" value="1" required> I reviewed this cancellation.</label>
                                            <label for="cancel-{{ $loop->index }}">Current password</label>
                                            <input class="form-control" id="cancel-{{ $loop->index }}" name="current_password" type="password" autocomplete="current-password" required>
                                            <button class="btn btn-default">Confirm cancellation</button>
                                        </form>
                                    </details>
                                @else
                                    <span aria-label="No actions available">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                {{ $rows->links() }}
            </div>
        @endif
    </section>
</div>
@endsection
