@if ($paginator->hasPages())
    <nav aria-label="Stranice" class="flex items-center justify-center gap-2">
        @if ($paginator->onFirstPage())<span class="pill bg-tile opacity-40">Prethodna</span>@else<a rel="prev" href="{{ $paginator->previousPageUrl() }}" class="pill bg-tile">Prethodna</a>@endif
        <span class="px-3">{{ $paginator->currentPage() }} od {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())<a rel="next" href="{{ $paginator->nextPageUrl() }}" class="pill bg-ink text-white">Sljedeća</a>@else<span class="pill bg-tile opacity-40">Sljedeća</span>@endif
    </nav>
@endif
