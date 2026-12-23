@extends('layouts.admin')

@section('title')
    Administration
@endsection

@section('content-header')
    <h1>Overview<small>Inventory and provisioning status</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Index</li>
    </ol>
@endsection

@section('content')
<div class="row na-admin-inventory" aria-label="Current system inventory">
    @foreach($counts as $label => $count)
        <div class="col-xs-6 col-md-4"><div class="box box-solid"><div class="box-body">
            <span class="text-muted">{{ $label }}</span><div class="na-admin-count">{{ number_format($count) }}</div>
        </div></div></div>
    @endforeach
</div>
<p class="text-muted">Inventory reflects recorded installation and suspension states.</p>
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
