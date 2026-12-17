@if ($paginator->hasPages())
    <nav class="pagination-nav" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="btn btn-ghost btn-sm is-disabled" aria-disabled="true">&laquo; Prev</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="btn btn-ghost btn-sm" rel="prev">&laquo; Prev</a>
        @endif

        <span class="pagination-status">
            Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}
            &middot; {{ number_format($paginator->total()) }} total
        </span>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="btn btn-ghost btn-sm" rel="next">Next &raquo;</a>
        @else
            <span class="btn btn-ghost btn-sm is-disabled" aria-disabled="true">Next &raquo;</span>
        @endif
    </nav>
@endif
