<div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
    <p class="text-xs text-slate-500">Page {{ $page['page'] }} of {{ $page['last_page'] }} · {{ number_format($page['total']) }} matching entries</p>
    @if($page['last_page'] > 1)
        @php
            $previousUrl = $baseUrl.'?'.http_build_query(array_merge($filters, ['page' => max(1, $page['page'] - 1)]));
            $nextUrl = $baseUrl.'?'.http_build_query(array_merge($filters, ['page' => min($page['last_page'], $page['page'] + 1)]));
        @endphp
        <nav class="flex items-center gap-2" aria-label="Log pagination">
            @if($page['page'] > 1)
                <a class="btn btn-light py-2" href="{{ $previousUrl }}">Previous</a>
            @endif
            @if($page['page'] < $page['last_page'])
                <a class="btn btn-light py-2" href="{{ $nextUrl }}">Next</a>
            @endif
        </nav>
    @endif
</div>
