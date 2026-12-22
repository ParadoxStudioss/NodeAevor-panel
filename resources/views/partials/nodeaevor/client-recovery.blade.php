@php($clientReady = \Pterodactyl\Services\NodeAevor\ClientAssets::ready(public_path('assets')))
<link rel="stylesheet" href="/nodeaevor/client-recovery.css?v=1">
<section id="na-client-recovery" data-ready="{{ $clientReady ? 'yes' : 'no' }}" data-basic="{{ request()->query('basic') === '1' ? 'yes' : 'no' }}" hidden>
    <aside class="na-recovery-nav">
        <a class="na-recovery-brand" href="/?basic=1"><img src="{{ $nodeaevorBrand['logoDark'] }}" alt=""> {{ $nodeaevorBrand['name'] }}</a>
        <a href="/?basic=1">Servers</a>
        <a href="/account?basic=1">Account</a>
        @if(Auth::user()?->root_admin)<a href="/admin">Administration</a>@endif
        <a href="/">Full workspace</a>
    </aside>
    <main class="na-recovery-main">
        <header><h1>Customer workspace</h1><p id="na-recovery-reason" role="status"></p></header>
        <div class="na-recovery-toolbar"><button type="button" id="na-recovery-refresh">Refresh</button><a href="/">Retry full interface</a></div>
        <div id="na-recovery-content" aria-live="polite"></div>
        <p class="na-recovery-note">Basic workspace uses the same authenticated client API and existing server permissions. For advanced tools, use the compiled interface.</p>
    </main>
</section>
