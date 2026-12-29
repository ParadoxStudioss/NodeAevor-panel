@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'basic'])

@section('title')
    Settings
@endsection

@section('content-header')
    <h1>Panel Settings<small>Name, language and sign-in policy.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Settings</li>
    </ol>
@endsection

@section('content')
    @yield('settings::nav')
    <div class="row na-entity-form na-config">
        <div class="col-xs-12">
            <div class="box">
                <div class="box-header with-border">
                    <h3 class="box-title">Panel Settings</h3>
                </div>
                <form action="{{ route('admin.settings') }}" method="POST">
                    <div class="box-body">
                        <div class="row">
                            <div class="form-group col-md-4">
                                <label class="control-label" for="cfg-app-name">Company Name</label>
                                <div>
                                    <input type="text" class="form-control" id="cfg-app-name" name="app:name" value="{{ old('app:name', config('app.name')) }}" />
                                    <p class="text-muted"><small>This is the name that is used throughout the panel and in emails sent to clients.</small></p>
                                </div>
                            </div>
                            <div class="form-group col-md-4">
                                <fieldset class="na-policy">
                                    <legend>Require two-factor authentication</legend>
                                    @php($level = old('pterodactyl:auth:2fa_required', config('pterodactyl.auth.2fa_required')))
                                    @foreach(['Optional', 'Admins only', 'All users'] as $value => $label)
                                        <label>
                                            <input type="radio" name="pterodactyl:auth:2fa_required" autocomplete="off"
                                                value="{{ $value }}" @checked($level == $value)>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                    <p class="text-muted">Selected users must set up a second factor to access the panel.</p>
                                </fieldset>
                            </div>
                            <div class="form-group col-md-4">
                                <label class="control-label" for="cfg-app-locale">Default Language</label>
                                <div>
                                    <select id="cfg-app-locale" name="app:locale" class="form-control">
                                        @foreach($languages as $key => $value)
                                            <option value="{{ $key }}" @if(old('app:locale', config('app.locale')) === $key) selected @endif>{{ $value }}</option>
                                        @endforeach
                                    </select>
                                    <p class="text-muted"><small>The default language to use when rendering UI components.</small></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="box-footer">
                        {!! csrf_field() !!}
                        <button type="submit" name="_method" value="PATCH" class="btn btn-sm btn-primary pull-right">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
