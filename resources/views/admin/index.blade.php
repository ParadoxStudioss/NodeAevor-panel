@extends('layouts.admin')

@section('title')
    Administration
@endsection

@section('content-header')
    <h1>Overview<small>Inventory and provisioning status</small></h1>
    <a href="{{ route('admin.servers.new') }}" class="btn btn-primary"><i class="fa fa-plus" aria-hidden="true"></i> Create server</a>
@endsection

@section('content')
<div class="na-admin-overview">
    <section aria-labelledby="inventory-heading">
        <h2 id="inventory-heading">Inventory</h2>
        @foreach(['Servers' => 'server', 'Nodes' => 'sitemap', 'Users' => 'users'] as $label => $icon)
            <a href="{{ route('admin.'.strtolower($label)) }}">
                <i class="fa fa-{{ $icon }}" aria-hidden="true"></i>
                <span>{{ $label }}</span><strong>{{ number_format($counts[$label]) }}</strong>
                <i class="fa fa-angle-right" aria-hidden="true"></i>
            </a>
        @endforeach
    </section>
    <section aria-labelledby="provision-heading">
        <h2 id="provision-heading">Server states</h2>
        <dl>
            @foreach(['Installing', 'Install failures', 'Suspended'] as $state)
                <div @class(['na-attention' => $counts[$state] > 0 && $state !== 'Installing'])>
                    <dt>{{ $state }}</dt><dd>{{ number_format($counts[$state]) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>
</div>
@if($inventoryModule)<div class="box box-info"><div class="box-header"><h3 class="box-title">{{ $inventoryModule['title'] }}</h3></div><div class="box-body"><p>{{ $inventoryModule['count'] }} servers match the configured attention criteria. {{ $inventoryModule['alert'] ? 'Threshold reached.' : 'Below threshold.' }}</p><a href="{{ route($inventoryModule['action']) }}" class="btn btn-default">Review servers</a></div></div>@endif
<section class="box" aria-labelledby="software-heading">
    <div class="box-header with-border">
        <h2 class="box-title" id="software-heading">Panel software</h2>
    </div>
    <div class="box-body na-software-info">
        <div>{{ $nodeaevorBrand['name'] }} <code>{{ config('app.version') }}</code></div>
        <a class="btn btn-default" href="https://github.com/ParadoxStudioss/NodeAevor-panel">Source repository</a>
    </div>
</section>
@endsection
