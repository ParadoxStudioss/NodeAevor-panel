<form class="na-directory-search" method="GET" action="{{ route($index) }}" role="search">
    <div>
        <label for="directory-filter" class="sr-only">{{ $hint }}</label>
        <input id="directory-filter" type="search" class="form-control" placeholder="{{ $hint }}" name="filter[{{ $field }}]" value="{{ is_string($term = request()->input('filter')[$field] ?? null) ? $term : '' }}">
        <button type="submit" class="btn btn-default">Search</button>
        @if(request()->has('filter'))
            <a href="{{ route($index) }}">Clear filters</a>
        @endif
    </div>
    <span class="text-muted">{{ number_format($total) }} {{ \Illuminate\Support\Str::plural('result', $total) }}</span>
</form>
