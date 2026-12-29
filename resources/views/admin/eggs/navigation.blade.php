@include('admin.partials.catalog')
<link rel="stylesheet" href="/nodeaevor/egg-desk.css?v=1">
<script defer src="/nodeaevor/egg-desk.js?v=1"></script>
@isset($egg)
    <nav class="na-entity-nav" aria-label="Egg pages">
        @foreach(['view' => 'Configuration', 'variables' => 'Variables', 'scripts' => 'Install script'] as $section => $title)
            @php($page = 'admin.nests.egg.' . $section)
            <a href="{{ route($page, $egg->id) }}" @if(request()->routeIs($page)) aria-current="page" @endif>{{ $title }}</a>
        @endforeach
        <a class="na-egg-export" href="{{ route('admin.nests.egg.export', $egg->id) }}">
            <i aria-hidden="true" class="fa fa-download"></i> Export egg
        </a>
    </nav>
@endisset
