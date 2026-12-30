@extends('layouts.admin')
@section('title', 'Branding studio')
@section('content-header')
<h1>Branding studio <small>Revision {{ $document['revision'] }}</small></h1>
@endsection
@section('owner-desk', 'na-owner')
@section('content')
@include('partials.nodeaevor.desk-index', ['sections' => ['document' => 'Document', 'preview' => 'Preview', 'domain' => 'Domains', 'history' => 'Revisions']])
@if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<div class="row">
<div class="col-md-7"><div class="box box-primary"><div class="box-header"><h3 class="box-title" id="desk-document" tabindex="-1">Brand document</h3></div><div class="box-body">
<form method="POST" action="{{ route('admin.nodeaevor.brand.change') }}">
@csrf
<input type="hidden" name="revision" value="{{ $document['revision'] }}">
<label for="brand-document">JSON configuration (import by pasting a document, export by copying)</label>
<textarea data-preview-url="{{ route('admin.nodeaevor.brand.preview') }}" data-revision="{{ $document['revision'] }}" id="brand-document" name="document" class="form-control" rows="18" maxlength="32768" spellcheck="false">{{ json_encode($draft, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</textarea>
<p class="help-block">Optional keys: light_canvas, light_accent, email_account_subject, email_account_line, email_install_subject, email_install_line, status_title, status_message. Mail text is plain prose; account and server action links remain fixed. Preview does not publish. Only verified operator-installed PNG assets and HTTPS support/legal links are accepted. DNS and TLS remain operator-managed. Upstream attribution remains visible.</p>
<label for="brand-password">Confirm current password for publication</label><input id="brand-password" name="current_password" type="password" class="form-control" autocomplete="current-password">
<div class="box-footer"><button name="operation" value="preview" class="btn btn-default">Preview</button> <button name="operation" value="publish" class="btn btn-primary">Publish</button> <button name="operation" value="reset" class="btn btn-warning">Reset to defaults</button></div>
</form></div></div></div>
<div class="col-md-5"><div class="box"><div class="box-header"><h3 class="box-title" id="desk-preview" tabindex="-1">Isolated preview</h3></div><div id="na-brand-preview" class="box-body" style="background:{{ $preview['canvas'] }};color:#F1F5F9;padding:24px;border-radius:8px">
<img id="na-brand-logo" src="{{ $preview['logoDark'] }}" alt="" width="56" height="56"><h2 id="na-brand-title">{{ $preview['title'] }}</h2><p id="na-brand-message">{{ $preview['loginMessage'] }}</p><span id="na-brand-accent" style="background:{{ $preview['accent'] }};color:{{ $preview['onAccent'] }};padding:8px 14px;border-radius:5px">Sign in</span><hr><p id="na-brand-company">{{ $preview['company'] }} · {{ $preview['footer'] }}</p><p>Based on Pterodactyl Panel.</p></div><div class="box-footer"><label><input id="na-brand-light" type="checkbox"> Preview light surface</label><p id="na-brand-live-status" role="status" aria-live="polite">Draft only; not published.</p><p>Tab preview: <img id="na-brand-favicon" src="{{ $preview['favicon'] }}" alt="" width="16" height="16"> <span id="na-brand-tab">{{ $preview['title'] }}</span></p></div></div>
<div class="box"><div class="box-header"><h3 class="box-title">Status and mail copy preview</h3></div><div class="box-body"><h4 id="na-brand-status-title">{{ $preview['statusTitle'] }}</h4><p id="na-brand-status-message">{{ $preview['statusMessage'] }}</p><small>Brand identity only. No operational status is asserted.</small><hr><strong id="na-brand-email-subject">{{ $preview['emailAccountSubject'] ?? 'Account created' }}</strong><p id="na-brand-email-line">{{ $preview['emailAccountLine'] ?? 'Default account message' }}</p><strong id="na-brand-install-subject">{{ $preview['emailInstallSubject'] ?? 'Server installed' }}</strong><p id="na-brand-install-line">{{ $preview['emailInstallLine'] ?? 'Default installation message' }}</p><p>Fixed account recovery and server links are not editable.</p></div></div>
<div class="box"><div class="box-header"><h3 class="box-title" id="desk-domain" tabindex="-1">Custom domain guidance</h3></div><div class="box-body"><p>Configured application URL: <code>{{ config('app.url') }}</code></p><ol><li>Operator verifies ownership and sets DNS for the chosen hostname.</li><li>Configure reverse proxy and a valid TLS certificate for the exact hostname.</li><li>Review APP_URL, trusted proxy, cookie domain, Wings allowed origins and OAuth redirect settings.</li><li>Verify sign-in, API and WebSocket connections in a disposable deployment before switching traffic.</li></ol><p>Publishing branding does not change DNS, issue certificates or alter the application URL.</p></div></div>
<div class="box"><div class="box-header"><h3 class="box-title" id="desk-history" tabindex="-1">Recent published revisions</h3></div><div class="box-body"><form method="POST" action="{{ route('admin.nodeaevor.brand.change') }}">@csrf
<input type="hidden" name="revision" value="{{ $document['revision'] }}"><label for="rollback-revision">Revision to restore</label><select class="form-control" id="rollback-revision" name="rollback_revision" required>@foreach($history as $item)<option value="{{ $item['revision'] }}">#{{ $item['revision'] }} · {{ $item['operation'] }} · {{ $item['created_at'] }}</option>@endforeach</select><label for="rollback-password">Current password</label><input id="rollback-password" name="current_password" type="password" class="form-control" required autocomplete="current-password"><button name="operation" value="rollback" class="btn btn-default" @if(!$history) disabled @endif>Restore as new revision</button></form></div></div></div>
</div>
@endsection

@section('footer-scripts')
@parent
<script defer src="/nodeaevor/brand-preview.js?v=1"></script>
@endsection
