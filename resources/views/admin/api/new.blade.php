@extends('layouts.admin')

@section('title')
    Application API
@endsection

@section('content-header')
    <h1>Create API key<small>Grant only the access this application needs.</small></h1>
    <a href="{{ route('admin.api.index') }}" class="btn btn-default">Back to keys</a>
@endsection

@section('content')
<link rel="stylesheet" href="/nodeaevor/access.css?v=1">
<form id="na-key-form" method="POST" action="{{ route('admin.api.new') }}">
    @csrf
    <section class="na-scope-list" aria-labelledby="scope-heading">
        <div class="na-scope-head">
            <h2 id="scope-heading">Permissions</h2>
            <div role="group" aria-label="Apply to all resources">
                <button type="button" class="btn btn-default btn-sm" data-bulk="r">Read all</button>
                <button type="button" class="btn btn-default btn-sm" data-bulk="rw">Read and write all</button>
                <button type="button" class="btn btn-default btn-sm" data-bulk="n">Clear access</button>
            </div>
        </div>
        @foreach($resources as $resource)
            <fieldset class="na-scope">
                <legend>{{ str_replace('_', ' ', title_case($resource)) }}</legend>
                @foreach(['n'=>'None', 'r'=>'Read', 'rw'=>'Read and write'] as $level=>$label)
                    <label>
                        <input type="radio" name="r_{{ $resource }}" data-level="{{ $level }}" value="{{ $permissions[$level] }}" @checked($level === 'n')>
                        {{ $label }}
                    </label>
                @endforeach
            </fieldset>
        @endforeach
    </section>
    <section class="na-key-review" aria-label="Review permissions">
        <label for="memoField">Description</label>
        <input id="memoField" type="text" name="memo" class="form-control" required>
        <p class="text-muted">Permissions are fixed when you create a key. To change access, replace the key and revoke the old one.</p>
        <p role="status" id="na-scope-total"></p>
        <button type="submit" class="btn btn-primary">Create API key</button>
    </section>
</form>
@endsection

@section('footer-scripts')
    @parent
    <script>
        (() => {
            const form = document.getElementById('na-key-form');
            const presets = form.querySelectorAll('[data-bulk]');
            function review() {
                const choices = [...form.querySelectorAll('[data-level]:checked')];
                const count = level => choices.filter(input => input.dataset.level === level).length;
                for (const preset of presets) {
                    preset.setAttribute('aria-pressed', String(choices.length > 0 && count(preset.dataset.bulk) === choices.length));
                }
                document.getElementById('na-scope-total').textContent =
                    count('r') + ' read only · ' + count('rw') + ' read and write · ' + count('n') + ' excluded';
            }
            for (const preset of presets) {
                preset.addEventListener('click', () => {
                    for (const input of form.querySelectorAll('[data-level]')) {
                        if (input.dataset.level === preset.dataset.bulk) input.checked = true;
                    }
                    review();
                });
            }
            form.addEventListener('change', review);
            window.addEventListener('pageshow', review);
            review();
        })();
    </script>
@endsection
