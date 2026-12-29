@extends('layouts.admin')

@section('title')
    Egg &rarr; {{ $egg->name }} &rarr; Variables
@endsection

@section('content-header')
    <h1>{{ $egg->name }}<small>Managing variables for this Egg.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li><a href="{{ route('admin.nests') }}">Nests</a></li>
        <li><a href="{{ route('admin.nests.view', $egg->nest->id) }}">{{ $egg->nest->name }}</a></li>
        <li><a href="{{ route('admin.nests.egg.view', $egg->id) }}">{{ $egg->name }}</a></li>
        <li class="active">Variables</li>
    </ol>
@endsection

@section('content')
@include('admin.eggs.navigation')
<div class="na-entity-form na-egg na-catalog">
<div class="na-variables-head">
    <h2>{{ $egg->variables->count() }} {{ \Illuminate\Support\Str::plural('variable', $egg->variables->count()) }}</h2>
    <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#newVariableModal">New variable</button>
</div>
<div class="na-variables">
    @forelse($egg->variables as $variable)
            <div class="box">
                <div class="box-header with-border">
                    <h3 class="box-title">{{ $variable->name }}</h3>
                </div>
                <form action="{{ route('admin.nests.egg.variables.edit', ['egg' => $egg->id, 'variable' => $variable->id]) }}" method="POST">
                    <div class="box-body">
                        <div class="form-group">
                            <label for="variable-{{ $variable->id }}-name" class="form-label">Name</label>
                            <input type="text" id="variable-{{ $variable->id }}-name" name="name" value="{{ $variable->name }}" class="form-control" />
                        </div>
                        <div class="form-group">
                            <label for="variable-{{ $variable->id }}-description" class="form-label">Description</label>
                            <textarea id="variable-{{ $variable->id }}-description" name="description" class="form-control" rows="3">{{ $variable->description }}</textarea>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-6">
                                <label for="variable-{{ $variable->id }}-env_variable" class="form-label">Environment Variable</label>
                                <input type="text" id="variable-{{ $variable->id }}-env_variable" name="env_variable" value="{{ $variable->env_variable }}" class="form-control" />
                            </div>
                            <div class="form-group col-md-6">
                                <label for="variable-{{ $variable->id }}-default_value" class="form-label">Default Value</label>
                                <input type="text" id="variable-{{ $variable->id }}-default_value" name="default_value" value="{{ $variable->default_value }}" class="form-control" />
                            </div>
                            <div class="col-xs-12">
                                <p class="text-muted small">This variable can be accessed in the startup command by using <code>{{ $variable->env_variable }}</code>.</p>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="variable-{{ $variable->id }}-options" class="form-label">Permissions</label>
                            <select id="variable-{{ $variable->id }}-options" name="options[]" class="pOptions form-control" multiple>
                                <option value="user_viewable" {{ (! $variable->user_viewable) ?: 'selected' }}>Users Can View</option>
                                <option value="user_editable" {{ (! $variable->user_editable) ?: 'selected' }}>Users Can Edit</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="variable-{{ $variable->id }}-rules" class="form-label">Input Rules</label>
                            <input type="text" id="variable-{{ $variable->id }}-rules" name="rules" class="form-control" value="{{ $variable->rules }}" />
                            <p class="text-muted small">These rules are defined using standard <a href="https://laravel.com/docs/11.x/validation#available-validation-rules" target="_blank">Laravel Framework validation rules</a>.</p>
                        </div>
                    </div>
                    <div class="box-footer">
                        {!! csrf_field() !!}
                        <button class="btn btn-sm btn-primary pull-right" name="_method" value="PATCH" type="submit">Save</button>
                        <button class="btn btn-sm btn-danger pull-left muted muted-hover" data-confirm-removal="Delete this variable?" name="_method" value="DELETE" type="submit">Delete variable</button>
                    </div>
                </form>
            </div>
    @empty
        <p class="text-muted">This egg has no configurable variables.</p>
    @endforelse
</div>
<div class="modal fade" id="newVariableModal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="variable-title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 id="variable-title" class="modal-title">Create New Egg Variable</h4>
            </div>
            <form action="{{ route('admin.nests.egg.variables', $egg->id) }}" method="POST">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="variable-new-name" class="control-label">Name <span class="field-required"></span></label>
                        <input type="text" id="variable-new-name" name="name" class="form-control" value="{{ old('name') }}"/>
                    </div>
                    <div class="form-group">
                        <label for="variable-new-description" class="control-label">Description</label>
                        <textarea id="variable-new-description" name="description" class="form-control" rows="3">{{ old('description') }}</textarea>
                    </div>
                    <div class="row">
                        <div class="form-group col-md-6">
                            <label for="variable-new-env_variable" class="control-label">Environment Variable <span class="field-required"></span></label>
                            <input type="text" id="variable-new-env_variable" name="env_variable" class="form-control" value="{{ old('env_variable') }}" />
                        </div>
                        <div class="form-group col-md-6">
                            <label for="variable-new-default_value" class="control-label">Default Value</label>
                            <input type="text" id="variable-new-default_value" name="default_value" class="form-control" value="{{ old('default_value') }}" />
                        </div>
                        <div class="col-xs-12">
                            <p class="text-muted small">This variable can be accessed in the startup command by entering <code>@{{environment variable value}}</code>.</p>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="variable-new-options" class="control-label">Permissions</label>
                        <select id="variable-new-options" name="options[]" class="pOptions form-control" multiple>
                            <option value="user_viewable">Users Can View</option>
                            <option value="user_editable">Users Can Edit</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="variable-new-rules" class="control-label">Input Rules <span class="field-required"></span></label>
                        <input type="text" id="variable-new-rules" name="rules" class="form-control" value="{{ old('rules', 'required|string|max:20') }}" placeholder="required|string|max:20" />
                        <p class="text-muted small">These rules are defined using standard <a href="https://laravel.com/docs/11.x/validation#available-validation-rules" target="_blank">Laravel Framework validation rules</a>.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    {!! csrf_field() !!}
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Create Variable</button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
        $('.pOptions').each(function () {
            const dialog = $(this).closest('.modal');
            $(this).select2(dialog.length ? { dropdownParent: dialog } : {});
        });
    </script>
@endsection
