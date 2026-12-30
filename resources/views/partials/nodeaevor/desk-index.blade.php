<nav class="na-desk-index" aria-label="On this page">
    @foreach($sections as $anchor => $label)
        <a href="#desk-{{ $anchor }}">{{ $label }}</a>
    @endforeach
</nav>
