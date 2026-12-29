<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <title>{{ $nodeaevorBrand['title'] }} - @yield('title')</title>
        <meta content="width=device-width, initial-scale=1" name="viewport">
        <meta name="_token" content="{{ csrf_token() }}">

        @include('layouts.scripts')

        @section('scripts')
            {!! Theme::css('vendor/select2/select2.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/bootstrap/bootstrap.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/adminlte/admin.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/adminlte/colors/skin-blue.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/sweetalert/sweetalert.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/animate/animate.min.css?t={cache-version}') !!}
            {!! Theme::css('css/pterodactyl.css?t={cache-version}') !!}
            <link rel="stylesheet" href="/nodeaevor/admin-libs/fontawesome/font-awesome.min.css?v=4.7.0">

            <!--[if lt IE 9]>
            <script src="https://oss.maxcdn.com/html5shiv/3.7.3/html5shiv.min.js"></script>
            <script src="https://oss.maxcdn.com/respond/1.4.2/respond.min.js"></script>
            <![endif]-->
        @show
        @include('partials.nodeaevor.head')
        <link rel="stylesheet" href="/nodeaevor/admin.css?v=7">
        <link rel="stylesheet" href="/nodeaevor/admin-surface.css?v=5">
        <link rel="stylesheet" href="/nodeaevor/administration.css?v=2">
        @if(strtoupper($nodeaevorBrand['accent']) === '#69A8FF' && strtoupper($nodeaevorBrand['canvas']) === '#0E131B')
            <style>html[data-theme="dark"] .na-admin { --accent:#7ddac9; --onAccent:#0c211e; --canvas:#101214; --info:var(--accent); }</style>
        @endif
        <script defer src="/nodeaevor/admin.js?v=3"></script>
        @if(config('nodeaevor.stage13.enabled'))<script defer src="/nodeaevor/admin-notifications.js?v=1"></script>@endif
    </head>
    <body class="hold-transition skin-blue na-admin na-desk">
        <a class="na-skip" href="#na-main-content">Skip to content</a>
        <div class="wrapper">
            <header class="main-header">
                <a href="{{ route('index') }}" class="logo" aria-label="{{ $nodeaevorBrand['name'] }}">
                    @foreach(['logoDark' => 'na-logo-dark', 'logoLight' => 'na-logo-light'] as $asset => $theme)
                        @if(in_array($nodeaevorBrand[$asset], ['/nodeaevor/branding/mark.svg','/nodeaevor/branding/mark-light.svg'], true))
                            <svg class="{{ $theme }}" viewBox="0 0 64 64" aria-hidden="true"><path fill="currentColor" d="M2 2H17L47 36V22L62 39V62H47L17 28V62H2Z"/><path fill="var(--accent)" d="M47 2H62V29L47 12Z"/></svg>
                        @else
                            <img class="{{ $theme }}" src="{{ $nodeaevorBrand[$asset] }}" alt="">
                        @endif
                    @endforeach
                    <span>{{ $nodeaevorBrand['name'] }}</span>
                </a>
                <nav class="navbar navbar-static-top">
                    <button type="button" class="sidebar-toggle" id="na-rail-toggle" aria-label="Toggle navigation" aria-controls="na-admin-navigation">
                        <span class="icon-bar" aria-hidden="true"></span>
                        <span class="icon-bar" aria-hidden="true"></span>
                        <span class="icon-bar" aria-hidden="true"></span>
                    </button>
                    <span class="na-admin-title">Administration</span>
                    <div class="navbar-custom-menu">
                        <ul class="nav navbar-nav">
                            <li><button type="button" class="na-admin-pref" id="na-admin-search" hidden aria-label="Search administration pages (Control or Command K)"><i class="fa fa-search" aria-hidden="true"></i><span>Search</span><kbd>Ctrl K</kbd></button></li>
                            <li><button type="button" class="na-admin-pref" data-na-theme aria-label="Cycle interface theme"><i class="fa fa-adjust" aria-hidden="true"></i></button></li>
                            <li><button type="button" class="na-admin-pref" data-na-motion aria-label="Toggle reduced motion"><i class="fa fa-pause" aria-hidden="true"></i></button></li>
                            @if(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled())<li><a href="{{ route('nodeaevor.staff.incidents') }}" aria-label="Incidents"><i class="fa fa-exclamation-triangle"></i> <span>Incidents</span></a></li>@endif
                        @if(config('nodeaevor.stage13.enabled'))<li><a href="/account/notifications" aria-label="Notification center"><i class="fa fa-bell" aria-hidden="true"></i> <span id="na-admin-notification-bell" aria-hidden="true"></span></a></li>@endif
                            <li class="user-menu">
                                <a href="{{ route('account') }}" aria-label="My account">
                                    <span class="na-user-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(Auth::user()->name_first, 0, 1)) }}</span>
                                    <span class="hidden-xs">{{ Auth::user()->name_first }} {{ Auth::user()->name_last }}</span>
                                </a>
                            </li>
                            <li><a href="{{ route('index') }}" aria-label="Customer workspace" data-toggle="tooltip" data-placement="bottom" title="Customer workspace"><i class="fa fa-server" aria-hidden="true"></i></a></li>
                            <li><a href="{{ route('auth.logout') }}" id="logoutButton" aria-label="Log out" data-toggle="tooltip" data-placement="bottom" title="Log out"><i class="fa fa-sign-out" aria-hidden="true"></i></a></li>
                        </ul>
                    </div>
                </nav>
            </header>
            <div id="na-rail-shade" aria-hidden="true" hidden></div>
            <aside class="main-sidebar" id="na-admin-navigation" aria-label="Administration">
                <button type="button" id="na-rail-close" aria-label="Close navigation">Administration <i class="fa fa-times" aria-hidden="true"></i></button>
                <nav class="sidebar" aria-label="Administration pages">
                    <ul class="sidebar-menu">
                        <li class="header">Workspace</li>
                        <li class="{{ Route::currentRouteName() !== 'admin.index' ?: 'active' }}">
                            <a href="{{ route('admin.index') }}">
                                <i class="fa fa-home"></i> <span>Overview</span>
                            </a>
                        </li>
                        <li><a href="{{ route('admin.nodeaevor.workspaces') }}"><i class="fa fa-th-large"></i> <span>Workspaces</span></a></li>
                        @if(config('nodeaevor.stage09.staff_overview'))<li><a href="{{ route('nodeaevor.staff.overview') }}"><i class="fa fa-dashboard"></i> <span>Staff inventory</span></a></li>@endif
                        <li class="header">Hosting</li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.servers') ?: 'active' }}">
                            <a href="{{ route('admin.servers') }}">
                                <i class="fa fa-server"></i> <span>Servers</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.nodes') ?: 'active' }}">
                            <a href="{{ route('admin.nodes') }}">
                                <i class="fa fa-sitemap"></i> <span>Nodes</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.users') ?: 'active' }}">
                            <a href="{{ route('admin.users') }}">
                                <i class="fa fa-users"></i> <span>Users</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.databases') ?: 'active' }}">
                            <a href="{{ route('admin.databases') }}">
                                <i class="fa fa-database"></i> <span>Databases</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.locations') ?: 'active' }}">
                            <a href="{{ route('admin.locations') }}">
                                <i class="fa fa-globe"></i> <span>Locations</span>
                            </a>
                        </li>
                        @if(config('nodeaevor.stage11.enabled'))<li><a href="{{ route('nodeaevor.staff.monitoring') }}"><i class="fa fa-line-chart"></i> <span>Node monitoring</span></a></li>@endif
                        @if(config('nodeaevor.stage10.topology'))<li><a href="{{ route('admin.nodeaevor.infrastructure') }}"><i class="fa fa-sitemap"></i> <span>Infrastructure topology</span></a></li>@endif
                        <li class="header">Provisioning</li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.nests') ?: 'active' }}">
                            <a href="{{ route('admin.nests') }}">
                                <i class="fa fa-cubes"></i> <span>Nests</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.mounts') ?: 'active' }}">
                            <a href="{{ route('admin.mounts') }}">
                                <i class="fa fa-folder-open-o"></i> <span>Mounts</span>
                            </a>
                        </li>
                        @if(config('nodeaevor.stage09.templates_enabled'))<li><a href="{{ route('admin.nodeaevor.templates') }}"><i class="fa fa-cubes"></i> <span>Provisioning templates</span></a></li>@endif
                        <li class="header">Operations</li>
                        @if(config('nodeaevor.sessions.enabled'))
                            <li><a href="{{ route('admin.nodeaevor.roles') }}"><i class="fa fa-shield"></i> <span>Role workspace</span></a></li>
                        @endif
                        @if(config('nodeaevor.stage09.admin_operations'))<li><a href="{{ route('admin.nodeaevor.staff-accounts') }}"><i class="fa fa-users"></i> <span>Staff accounts</span></a></li>@endif
                        @if(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled())<li><a href="{{ route('nodeaevor.staff.incidents') }}" aria-label="Incidents"><i class="fa fa-exclamation-triangle"></i> <span>Incidents</span></a></li>@endif
                        @if(config('nodeaevor.stage15.enabled'))<li><a href="{{ route('admin.nodeaevor.public-status') }}"><i class="fa fa-signal"></i> <span>Public status</span></a></li>@endif
                        @if(config('nodeaevor.stage13.enabled'))<li><a href="{{ route('admin.nodeaevor.communications') }}"><i class="fa fa-bullhorn"></i> <span>Communications</span></a></li>@endif
                        @if(config('nodeaevor.stage09.admin_operations'))<li><a href="{{ route('admin.nodeaevor.operations') }}"><i class="fa fa-clock-o"></i> <span>Administrative operations</span></a></li>@endif
                        <li class="header">Panel</li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.settings') ?: 'active' }}">
                            <a href="{{ route('admin.settings')}}">
                                <i class="fa fa-wrench"></i> <span>Settings</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.api') ?: 'active' }}">
                            <a href="{{ route('admin.api.index')}}">
                                <i class="fa fa-code"></i> <span>Application API</span>
                            </a>
                        </li>
                        @if(config('nodeaevor.stage18.mcp'))<li><a href="{{ route('admin.nodeaevor.mcp') }}"><i class="fa fa-plug"></i> <span>MCP integrations</span></a></li>@endif
                        @if(config('nodeaevor.stage09.branding_studio'))
                        <li><a href="{{ route('admin.nodeaevor.brand') }}"><i class="fa fa-paint-brush"></i> <span>Branding studio</span></a></li>
                        @endif
                        @if(config('nodeaevor.stage09.module_manager'))<li><a href="{{ route('admin.nodeaevor.modules') }}"><i class="fa fa-puzzle-piece"></i> <span>Modules</span></a></li>@endif
                        @if(config('nodeaevor.stage09.settings_audit'))<li><a href="{{ route('admin.nodeaevor.settings-history') }}"><i class="fa fa-history"></i> <span>Settings history</span></a></li>@endif
                    </ul>
                </nav>
            </aside>
            <div class="content-wrapper">
                <section class="content-header">
                    @yield('content-header')
                </section>
                <section class="content" id="na-main-content" tabindex="-1">
                    @if(config('nodeaevor.stage13.enabled'))<div id="na-admin-notification-banners" role="region" aria-label="Announcements" aria-live="polite"></div>@endif
                    <div class="row">
                        <div class="col-xs-12">
                            @if (count($errors) > 0)
                                <div class="alert alert-danger">
                                    There was an error validating the data provided.<br><br>
                                    <ul>
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            @foreach (Alert::getMessages() as $type => $messages)
                                @foreach ($messages as $message)
                                    <div class="alert alert-{{ $type }} alert-dismissable" role="alert">
                                        {{ $message }}
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                    @yield('content')
                </section>
            </div>
            <footer class="main-footer">
                <div class="pull-right small text-gray" style="margin-right:10px;margin-top:-7px;">
                    <strong><i class="fa fa-fw {{ $appIsGit ? 'fa-git-square' : 'fa-code-fork' }}"></i></strong> {{ $appVersion }}<br />
                    <strong><i class="fa fa-fw fa-clock-o"></i></strong> {{ round(microtime(true) - LARAVEL_START, 3) }}s
                </div>
                @if($nodeaevorBrand['footer']) <span>{{ $nodeaevorBrand['footer'] }} · </span> @endif
                @if($nodeaevorBrand['supportUrl']) <a href="{{ $nodeaevorBrand['supportUrl'] }}" rel="noopener noreferrer">Support</a> · @endif
                @if($nodeaevorBrand['legalUrl']) <a href="{{ $nodeaevorBrand['legalUrl'] }}" rel="noopener noreferrer">Legal</a> · @endif
                Based on Pterodactyl Panel. Copyright &copy; 2015 - {{ date('Y') }} <a href="https://pterodactyl.io/">Pterodactyl Software</a>.
            </footer>
        </div>
        @section('footer-scripts')
            <script src="/js/keyboard.polyfill.js" type="application/javascript"></script>
            <script>keyboardeventKeyPolyfill.polyfill();</script>

            {!! Theme::js('vendor/jquery/jquery.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/sweetalert/sweetalert.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/bootstrap/bootstrap.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/slimscroll/jquery.slimscroll.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/adminlte/app.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/bootstrap-notify/bootstrap-notify.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/select2/select2.full.min.js?t={cache-version}') !!}
            {!! Theme::js('js/admin/functions.js?t={cache-version}') !!}
            <script src="/js/autocomplete.js" type="application/javascript"></script>

            @if(Auth::user()->root_admin)
                <script>
                    $('#logoutButton').on('click', function (event) {
                        event.preventDefault();

                        var that = this;
                        swal({
                            title: 'Do you want to log out?',
                            type: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#d9534f',
                            cancelButtonColor: '#d33',
                            confirmButtonText: 'Log out'
                        }, function () {
                             $.ajax({
                                type: 'POST',
                                url: '{{ route('auth.logout') }}',
                                data: {
                                    _token: '{{ csrf_token() }}'
                                },complete: function () {
                                    window.location.href = '{{route('auth.login')}}';
                                }
                        });
                    });
                });
                </script>
            @endif

            <script>
                $(function () {
                    $('[data-toggle="tooltip"]').tooltip();
                })
            </script>
        @show
    </body>
</html>
