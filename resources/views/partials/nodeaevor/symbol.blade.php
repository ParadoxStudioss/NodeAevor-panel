@foreach(['logoDark' => 'na-logo-dark', 'logoLight' => 'na-logo-light'] as $asset => $theme)
    @if(in_array($nodeaevorBrand[$asset], ['/nodeaevor/branding/mark.svg','/nodeaevor/branding/mark-light.svg'], true))
        <svg class="{{ $theme }}" viewBox="0 0 64 64" aria-hidden="true"><path fill="currentColor" d="M2 2H17L47 36V22L62 39V62H47L17 28V62H2Z"/><path fill="var(--accent)" d="M47 2H62V29L47 12Z"/></svg>
    @else
        <img class="{{ $theme }}" src="{{ $nodeaevorBrand[$asset] }}" alt="">
    @endif
@endforeach
