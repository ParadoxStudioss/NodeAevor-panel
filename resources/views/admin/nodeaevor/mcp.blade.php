@extends('layouts.admin')
@section('title') MCP integrations @endsection
@section('content-header')<h1>MCP integrations <small>Server-scoped AI access</small></h1>@endsection
@section('owner-desk', 'na-owner')
@section('content')
@include('partials.nodeaevor.desk-index', ['sections' => ['connect' => 'Connection', 'power' => 'Power requests', 'audit' => 'Tool history']])
<div class="na-ops-header"><div><h2 id="desk-connect" tabindex="-1">Connection</h2><p>Generate a dedicated MCP credential in Account → Sessions. The credential is shown once and is not accepted by legacy API endpoints.</p>
<code class="na-mcp-endpoint" tabindex="0">{{ rtrim(config('app.url'),'/') }}/mcp</code>
<p>Choose Streamable HTTP in your client and send the scoped credential in the Authorization Bearer header. Responses are JSON. Supported protocol versions are <code>2025-11-25</code> and <code>2025-06-18</code>.</p>
<p>Use HTTPS. Tool discovery lists the actions available to this credential and its bound server.</p></div><a class="btn btn-primary" href="/account/sessions">Manage my credentials</a></div>
<p class="text-muted">Power is {{ config('nodeaevor.stage18.mcp_power')?'enabled for explicitly scoped credentials':'disabled' }}. Every power operation requires an independent Owner approval and a fresh credential. Approval does not dispatch the operation.</p>
<div class="box"><div class="box-header"><h3 class="box-title" id="desk-power" tabindex="-1">Power requests</h3></div><div class="box-body">
@if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@forelse($approvals as $a)
<div class="na-feature-card"><h4>{{ $a->action }} · {{ $a->server_name ?? 'Removed server' }} (#{{ $a->server_id }})</h4>
<p>Operation <code>{{ $a->id }}</code> · Actor #{{ $a->actor_id }} · {{ $a->receipt_state ?? ($a->expires_at<=time() && in_array($a->state,['pending','approved'])?'expired':$a->state) }} · Review expires {{ gmdate('Y-m-d H:i:s',$a->expires_at) }} UTC</p>
@if($a->state==='pending' && $a->expires_at>time() && config('nodeaevor.stage18.mcp_power'))
<form method="POST" action="{{ route('admin.nodeaevor.mcp.review') }}" class="form-inline">
@csrf
<input type="hidden" name="operation" value="{{ $a->id }}">
<label>Confirm exact request <input type="checkbox" name="reviewed" value="1" required></label>
<label> Current password <input type="password" name="password" autocomplete="current-password" class="form-control" required></label>
<button type="submit" class="btn btn-primary" name="decision" value="approved">Approve for this operation</button>
<button type="submit" class="btn btn-default" name="decision" value="denied">Deny</button>
</form>
@endif
</div>
@empty <p class="na-blank">No MCP power requests.</p> @endforelse
</div></div>
<div class="box"><div class="box-header"><h3 class="box-title" id="desk-audit" tabindex="-1">Recent authorized tool requests</h3></div><div class="box-body table-responsive">
<table class="table"><thead><tr><th>UTC</th><th>Actor</th><th>Server</th><th>Tool</th><th>Admission</th></tr></thead><tbody>
@forelse($events as $event)<tr><td>{{ gmdate('Y-m-d H:i:s',$event->occurred_at) }}</td><td>{{ $event->actor_id }}</td><td>{{ $event->server_id }}</td><td>{{ $event->tool }}</td><td>{{ $event->outcome }}</td></tr>@empty<tr><td colspan="5">No events recorded.</td></tr>@endforelse</tbody></table>
<p class="text-muted">The audit records admission only. Check operation receipts for actual dispatch outcome. No tool arguments, token or response content is stored.</p>
</div></div>
@endsection
