<link rel="icon" type="image/png" href="{{ $nodeaevorBrand['favicon'] }}">
<link rel="apple-touch-icon" href="{{ $nodeaevorBrand['appIcon'] }}">
<link rel="manifest" href="{{ route('nodeaevor.manifest', [], false) }}">
<meta name="theme-color" content="{{ $nodeaevorBrand['canvas'] }}">
@include('partials.nodeaevor.appearance')
<link rel="stylesheet" href="/nodeaevor/console-workspace.css?v=1">
<style>:root{--na-brand-accent:{{ $nodeaevorBrand['accent'] }};--na-brand-on-accent:{{ $nodeaevorBrand['onAccent'] }};--na-brand-canvas:{{ $nodeaevorBrand['canvas'] }};--na-brand-light-canvas:{{ $nodeaevorBrand['lightCanvas'] }};--na-brand-light-accent:{{ $nodeaevorBrand['lightAccent'] }};--na-brand-light-on-accent:{{ $nodeaevorBrand['lightOnAccent'] }};}</style>
