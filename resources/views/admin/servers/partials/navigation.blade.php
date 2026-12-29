<link rel="stylesheet" href="/nodeaevor/entities.css?v=1">
<link rel="stylesheet" href="/nodeaevor/server-desk.css?v=1">
<nav class="na-entity-nav" aria-label="Server pages">
    @foreach(['' => 'Overview', '.details' => 'Details', '.build' => 'Resources', '.startup' => 'Startup',
              '.database' => 'Databases', '.mounts' => 'Mounts', '.manage' => 'Manage', '.delete' => 'Delete'] as $suffix => $label)
        @continue(!in_array($suffix, ['', '.manage', '.delete'], true) && !$server->isInstalled())
        @php($page = 'admin.servers.view' . $suffix)
        <a href="{{ route($page, $server->id) }}" @if(request()->routeIs($page)) aria-current="page" @endif
           @if($suffix === '.delete') class="na-remove" @endif>{{ $label }}</a>
    @endforeach
    <a href="/server/{{ $server->uuidShort }}" target="_blank" rel="noopener">Open server
        <span class="sr-only">in a new tab</span><i class="fa fa-external-link" aria-hidden="true"></i>
    </a>
</nav>
