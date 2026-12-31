@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'mail'])

@section('title')
    Mail Settings
@endsection

@section('content-header')
    <h1>Mail Settings<small>Delivery and sender information.</small></h1>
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
                    <h3 class="box-title">Email Settings</h3>
                </div>
                @if($disabled)
                    <div class="box-body">
                        <div class="row">
                            <div class="col-xs-12">
                                <div class="alert alert-info no-margin-bottom">
                                    This interface is limited to instances using SMTP as the mail driver. Please either use <code>php artisan p:environment:mail</code> command to update your email settings, or set <code>MAIL_MAILER=smtp</code> in your environment file.
                                </div>
                            </div>
                        </div>
                    </div>
                @else
                    <form id="mailSettings" method="POST" action="{{ route('admin.settings.mail') }}">
                        <div class="box-body">
                            <div class="row">
                                <div class="form-group col-md-6">
                                    <label class="control-label" for="cfg-mail-mailers-smtp-host">SMTP Host</label>
                                    <div>
                                        <input required type="text" class="form-control" id="cfg-mail-mailers-smtp-host" name="mail:mailers:smtp:host" value="{{ old('mail:mailers:smtp:host', config('mail.mailers.smtp.host')) }}" />
                                        <p class="text-muted small">Enter the SMTP server address that mail should be sent through.</p>
                                    </div>
                                </div>
                                <div class="form-group col-md-2">
                                    <label class="control-label" for="cfg-mail-mailers-smtp-port">SMTP Port</label>
                                    <div>
                                        <input required type="number" class="form-control" id="cfg-mail-mailers-smtp-port" name="mail:mailers:smtp:port" value="{{ old('mail:mailers:smtp:port', config('mail.mailers.smtp.port')) }}" />
                                        <p class="text-muted small">Enter the SMTP server port that mail should be sent through.</p>
                                    </div>
                                </div>
                                <div class="form-group col-md-4">
                                    <label class="control-label" for="cfg-mail-mailers-smtp-encryption">Encryption</label>
                                    <div>
                                        @php
                                            $encryption = old('mail:mailers:smtp:encryption', config('mail.mailers.smtp.encryption'));
                                        @endphp
                                        <select id="cfg-mail-mailers-smtp-encryption" name="mail:mailers:smtp:encryption" class="form-control">
                                            <option value="" @if(empty($encryption)) selected @endif>Opportunistic TLS</option>
                                            <option value="tls" @if($encryption === 'tls') selected @endif>Require TLS (STARTTLS)</option>
                                            <option value="ssl" @if($encryption === 'ssl') selected @endif>Implicit TLS (SMTPS)</option>
                                        </select>
                                        <p class="text-muted small">Port 465 always uses implicit TLS. Opportunistic TLS allows plaintext when the server does not offer STARTTLS.</p>
                                    </div>
                                </div>
                                <div class="form-group col-md-6">
                                    <label class="control-label" for="cfg-mail-mailers-smtp-username">Username <span class="field-optional"></span></label>
                                    <div>
                                        <input type="text" class="form-control" id="cfg-mail-mailers-smtp-username" name="mail:mailers:smtp:username" value="{{ old('mail:mailers:smtp:username', config('mail.mailers.smtp.username')) }}" />
                                        <p class="text-muted small">The username to use when connecting to the SMTP server.</p>
                                    </div>
                                </div>
                                <div class="form-group col-md-6">
                                    <label class="control-label" for="cfg-mail-mailers-smtp-password">Password <span class="field-optional"></span></label>
                                    <div>
                                        <input type="password" autocomplete="new-password" class="form-control" id="cfg-mail-mailers-smtp-password" name="mail:mailers:smtp:password"/>
                                        <p class="text-muted small">The password to use in conjunction with the SMTP username. Leave blank to continue using the existing password. To set the password to an empty value enter <code>!e</code> into the field.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <hr />
                                <div class="form-group col-md-6">
                                    <label class="control-label" for="cfg-mail-from-address">Mail From</label>
                                    <div>
                                        <input required type="email" class="form-control" id="cfg-mail-from-address" name="mail:from:address" value="{{ old('mail:from:address', config('mail.from.address')) }}" />
                                        <p class="text-muted small">Enter an email address that all outgoing emails will originate from.</p>
                                    </div>
                                </div>
                                <div class="form-group col-md-6">
                                    <label class="control-label" for="cfg-mail-from-name">Mail From Name <span class="field-optional"></span></label>
                                    <div>
                                        <input type="text" class="form-control" id="cfg-mail-from-name" name="mail:from:name" value="{{ old('mail:from:name', config('mail.from.name')) }}" />
                                        <p class="text-muted small">The name that emails should appear to come from.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="box-footer">
                            {{ csrf_field() }}
                            <div class="pull-right">
                                <button type="button" id="testButton" class="btn btn-sm btn-success">Save and test</button>
                                <button type="submit" id="saveButton" class="btn btn-sm btn-primary">Save</button>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection

@section('footer-scripts')
    @parent

    <script>
        function saveSettings() {
            const buttons = $('#testButton, #saveButton').prop('disabled', true);
            return $.ajax({
                method: 'PATCH',
                url: '/admin/settings/mail',
                contentType: 'application/json',
                data: JSON.stringify({
                    'mail:mailers:smtp:host': $('input[name="mail:mailers:smtp:host"]').val(),
                    'mail:mailers:smtp:port': $('input[name="mail:mailers:smtp:port"]').val(),
                    'mail:mailers:smtp:encryption': $('select[name="mail:mailers:smtp:encryption"]').val(),
                    'mail:mailers:smtp:username': $('input[name="mail:mailers:smtp:username"]').val(),
                    'mail:mailers:smtp:password': $('input[name="mail:mailers:smtp:password"]').val(),
                    'mail:from:address': $('input[name="mail:from:address"]').val(),
                    'mail:from:name': $('input[name="mail:from:name"]').val()
                }),
                headers: { 'X-CSRF-Token': $('input[name="_token"]').val() }
            }).fail(function (jqXHR) {
                showErrorDialog(jqXHR, 'save');
            }).always(function () {
                buttons.prop('disabled', false);
            });
        }

        function saveAndTestSettings() {
            if (!document.getElementById('mailSettings').reportValidity()) return;
            swal({
                type: 'info',
                title: 'Save and test mail settings?',
                text: 'This updates the panel configuration and sends a test email to your account.',
                showCancelButton: true,
                confirmButtonText: 'Save and test',
                closeOnConfirm: false,
                showLoaderOnConfirm: true
            }, function () {
                saveSettings().done(function () {
                    $.ajax({
                        method: 'POST',
                        url: '/admin/settings/mail/test',
                        headers: { 'X-CSRF-TOKEN': $('input[name="_token"]').val() }
                    }).fail(function (jqXHR) {
                        showErrorDialog(jqXHR, 'test');
                    }).done(function () {
                        swal({
                            title: 'Success',
                            text: 'The mail transport accepted the test message.',
                            type: 'success'
                        });
                    });
                });
            });
        }

        function showErrorDialog(jqXHR, verb) {
            const message = verb === 'test'
                ? 'Settings were saved. Check the mail transport before trying the delivery test again.'
                : jqXHR.status === 422
                    ? 'Check the host, port and sender address before saving again.'
                    : 'Reload the page and check the current configuration before retrying.';
            swal({
                title: verb === 'test' ? 'Delivery test failed' : 'Could not confirm save',
                text: message,
                type: 'error'
            });
        }

        $(document).ready(function () {
            $('#testButton').on('click', saveAndTestSettings);
            $('#mailSettings').on('submit', function (event) {
                event.preventDefault();
                saveSettings().done(function () {
                    swal({
                        title: 'Success',
                        text: 'Mail settings have been updated successfully and the queue worker was restarted to apply these changes.',
                        type: 'success'
                    });
                });
            });
        });
    </script>
@endsection
