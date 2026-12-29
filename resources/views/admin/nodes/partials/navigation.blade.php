<link rel="stylesheet" href="/nodeaevor/entities.css?v=1">
<nav class="na-entity-nav" aria-label="Node pages">
    @foreach(['admin.nodes.view' => 'Overview', 'admin.nodes.view.settings' => 'Settings',
              'admin.nodes.view.configuration' => 'Configuration', 'admin.nodes.view.allocation' => 'Allocations',
              'admin.nodes.view.servers' => 'Servers'] as $page => $label)
        <a href="{{ route($page, $node->id) }}" @if(request()->routeIs($page)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
