@extends('layouts.admin')

@section('title')
    Application API
@endsection

@section('content-header')
    <h1>Application API<small>Manage credentials for applications that access the panel.</small></h1>
    <a href="{{ route('admin.api.new') }}" class="btn btn-primary">Create API key</a>
@endsection

@section('content')
<link rel="stylesheet" href="/nodeaevor/access.css?v=1">
<p id="na-keys-empty" class="na-directory-empty" @if($keys->isNotEmpty()) hidden @endif>No application keys.</p>
@if($keys->isNotEmpty())
<div class="na-directory" id="na-keys">
    <table class="table" role="table" aria-label="Application keys">
        <thead role="rowgroup">
            <tr role="row">@foreach(['Description', 'Key', 'Last used', 'Created', 'Creator', 'Access'] as $label)<th scope="col" role="columnheader">{{ $label }}</th>@endforeach</tr>
        </thead>
        <tbody role="rowgroup">
        @foreach($keys as $key)
            <tr role="row">
                <td role="cell">{{ $key->memo }}</td>
                <td role="cell" data-label="Key">
                    @if(Auth::user()->is($key->user))
                        <details>
                            <summary>Key {{ $key->identifier }}</summary>
                            <code>{{ $key->identifier . decrypt($key->token) }}</code>
                        </details>
                    @else
                        <code>{{ $key->identifier }}****</code>
                    @endif
                </td>
                <td role="cell" data-label="Last used">
                    @if($key->last_used_at)
                        @datetimeHuman($key->last_used_at)
                    @else
                        Never
                    @endif
                </td>
                <td role="cell" data-label="Created">@datetimeHuman($key->created_at)</td>
                <td role="cell" data-label="Creator"><a href="{{ route('admin.users.view', $key->user->id) }}">{{ $key->user->username }}</a></td>
                <td role="cell" data-label="Access">
                    <button type="button" class="btn btn-danger btn-sm" data-action="revoke-key" data-attr="{{ $key->identifier }}" aria-label="Revoke {{ $key->memo }}">Revoke</button>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
@endsection

@section('footer-scripts')
    @parent
    <script>
        $(document).ready(function() {
            $('[data-action="revoke-key"]').click(function (event) {
                var self = $(this);
                event.preventDefault();
                swal({
                    type: 'error',
                    title: 'Revoke API Key',
                    text: 'Once this API key is revoked any applications currently using it will stop working.',
                    showCancelButton: true,
                    allowOutsideClick: true,
                    closeOnConfirm: false,
                    confirmButtonText: 'Revoke',
                    confirmButtonColor: '#d9534f',
                    showLoaderOnConfirm: true
                }, function () {
                    $.ajax({
                        method: 'DELETE',
                        url: '/admin/api/revoke/' + self.data('attr'),
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        }
                    }).done(function () {
                        swal({
                            type: 'success',
                            title: '',
                            text: 'API Key has been revoked.'
                        });
                        self.closest('tr').remove();
                        if (!$('#na-keys tbody tr').length) {
                            $('#na-keys').remove();
                            $('#na-keys-empty').prop('hidden', false);
                        }
                    }).fail(function () {
                        swal({
                            type: 'error',
                            title: 'Whoops!',
                            text: 'An error occurred while attempting to revoke this key.'
                        });
                    });
                });
            });
        });
    </script>
@endsection
