@include('partials/admin.settings.notice')

@section('settings::nav')
    @yield('settings::notice')
    <link rel="stylesheet" href="/nodeaevor/entities.css?v=1">
    <link rel="stylesheet" href="/nodeaevor/settings.css?v=1">
    <nav class="na-entity-nav" aria-label="Panel settings">
        @foreach(['basic' => 'General', 'mail' => 'Mail', 'advanced' => 'Advanced'] as $tab => $label)
            <a href="{{ route($tab === 'basic' ? 'admin.settings' : 'admin.settings.' . $tab) }}"
               @if($activeTab === $tab) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
@endsection
