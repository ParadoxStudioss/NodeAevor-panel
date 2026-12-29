@extends('layouts.admin')
@section('title', 'Workspaces')
@section('content-header')
    <h1>Workspaces<small>Configuration and access requirements</small></h1>
@endsection
@section('content')
<link rel="stylesheet" href="/nodeaevor/desk-tools.css?v=1">
<script defer src="/nodeaevor/desk-tools.js?v=1"></script>
<div class="na-tools">
    <div class="na-tools-strip">
        <span>Configured <strong>{{ count(array_filter($items, fn($item) => config('nodeaevor.' . $item[1]))) }} / {{ count($items) }}</strong></span>
        <span>Client entry <strong>{{ $clientReady ? 'Present' : 'Missing' }}</strong></span>
        <span>Your MFA <strong>{{ Auth::user()->use_totp ? 'Enabled' : 'Disabled' }}</strong></span>
        <div class="na-tools-jump">
            <a href="/">Customer workspace</a>
            <a href="/?basic=1">Basic mode</a>
        </div>
    </div>
    @unless($clientReady)
        <p class="alert alert-warning">The compiled customer entry is missing. Build the production assets and check the manifest.</p>
    @endunless
    <p class="text-muted">These settings are read-only. Access still depends on your account and the requirements below. Check service health separately.</p>
    <section class="box" aria-labelledby="na-directory-heading" data-filter-list>
        <div class="na-tools-head">
            <h2 id="na-directory-heading">Directory</h2>
            <div class="na-filter-tools" hidden>
                <input type="search" class="form-control" placeholder="Find a workspace" aria-label="Find a workspace" aria-controls="na-directory">
                <select aria-label="Workspace configuration" class="form-control" aria-controls="na-directory">
                    <option value="">All workspaces</option>
                    <option value="on">Configured</option>
                    <option value="off">Disabled</option>
                </select>
                <span role="status"></span>
            </div>
        </div>
        <ul class="na-tool-list" id="na-directory">
            @foreach($items as [$title, $key, $env, $route, $requirements])
                @php($enabled = (bool) config('nodeaevor.' . $key))
                <li data-state="{{ $enabled ? 'on' : 'off' }}">
                    <div>
                        <h3>{{ $title }}</h3>
                        <span class="na-tool-state">{{ $enabled ? 'Configured' : 'Disabled' }}</span>
                    </div>
                    <div>
                        <p>{{ $requirements }}</p>
                        <code>{{ $env }}</code>
                    </div>
                    @if($enabled)
                        <a href="{{ $route ? route($route) : '/' }}" aria-label="{{ $route ? 'Open ' . $title : 'View servers for ' . $title }}">
                            {{ $route ? 'Open' : 'Servers' }} <i class="fa fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="na-no-match" hidden>No workspaces match. Change the search or configuration filter.</p>
    </section>
    <details class="box na-settings-list" data-filter-list>
        <summary>All feature gates <span>{{ count($gates) }} settings</span></summary>
        <div class="na-filter-tools" hidden>
            <input type="search" class="form-control" placeholder="Find a setting or path" aria-label="Find a setting or path" aria-controls="na-flags">
            <select aria-label="Setting state" class="form-control" aria-controls="na-flags">
                <option value="">All settings</option>
                <option value="changed">Different from default</option>
                <option value="on">Enabled</option>
                <option value="off">Disabled</option>
            </select>
            <span role="status"></span>
        </div>
        <div tabindex="0" role="region" aria-label="Feature settings" class="table-responsive">
            <table class="table" id="na-flags">
                <thead><tr><th scope="col">Setting</th><th scope="col">Configuration path</th><th scope="col">Current</th><th scope="col">Default</th></tr></thead>
                <tbody>
                @foreach($gates as $gate)
                    <tr data-state="{{ $gate['configured'] ? 'on' : 'off' }}" @if($gate['configured'] !== $gate['default']) data-changed @endif>
                        <th scope="row"><code>{{ $gate['name'] }}</code></th>
                        <td>{{ $gate['key'] }}</td>
                        <td><span class="na-tool-state">{{ $gate['configured'] ? 'Enabled' : 'Disabled' }}</span></td>
                        <td>{{ $gate['default'] ? 'Enabled' : 'Disabled' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="na-no-match" hidden>No matching settings. Change the search or state filter.</p>
    </details>
</div>
@endsection
