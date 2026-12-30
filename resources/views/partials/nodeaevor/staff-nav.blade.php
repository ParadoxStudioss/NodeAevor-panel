@php
    $sections = [
        'overview' => ['Servers', 'M4 4h16v6H4zM4 14h16v6H4zM7 7h1M7 17h1',
            config('nodeaevor.stage09.staff_overview') && app(\Pterodactyl\Services\NodeAevor\Permissions\RoleStore::class)->decide(auth()->user(), 'dashboard.read', [])['allowed']],
        'monitoring' => ['Monitoring', 'M2 12h5l3-8 4 16 3-8h5', \Pterodactyl\Services\NodeAevor\Stage11\Monitor::enabled()],
        'incidents' => ['Incidents', 'M12 3 2 20h20L12 3zM12 10v4m0 3v.1', \Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled()],
        'infrastructure' => ['Topology', 'M9 3h6v5H9zM3 16h6v5H3zM15 16h6v5h-6zM12 8v4M6 16v-4h12v4', config('nodeaevor.stage10.topology')],
    ];
@endphp
<nav aria-label="Staff workspace" class="na-staff-rail">
    <button type="button" hidden aria-expanded="true" aria-controls="staff-links" data-rail-toggle>
        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 5h18v14H3zM9 5v14"/></svg>
        <span>Staff tools</span>
    </button>
    <div id="staff-links">
        @foreach($sections as $key => [$title, $path, $enabled])
            @if($enabled)
                <a href="{{ route('nodeaevor.staff.'.$key) }}" title="{{ $title }}"
                   @if(request()->routeIs('nodeaevor.staff.'.$key, 'nodeaevor.staff.'.$key.'.*')) aria-current="page" @endif>
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="{{ $path }}"/></svg>
                    <span>{{ $title }}</span>
                </a>
            @endif
        @endforeach
        <a href="{{ route('index') }}" title="Customer workspace">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M9 5l-7 7 7 7m-7-7h20"/></svg>
            <span>Customer workspace</span>
        </a>
    </div>
</nav>
