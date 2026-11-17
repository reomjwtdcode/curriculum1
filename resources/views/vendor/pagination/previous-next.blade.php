{{-- Previous/Next pagination, registered in AppServiceProvider as the simple view. --}}
@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagination">
        <p class="pagination-summary">Page {{ $paginator->currentPage() }}</p>
        <ul class="pagination-list">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pagination-link pagination-step" aria-disabled="true"><span aria-hidden="true">&larr;</span> Previous</span>
                @else
                    <a class="pagination-link pagination-step" href="{{ $paginator->previousPageUrl() }}" rel="prev"><span aria-hidden="true">&larr;</span> Previous</a>
                @endif
            </li>
            <li>
                @if ($paginator->hasMorePages())
                    <a class="pagination-link pagination-step" href="{{ $paginator->nextPageUrl() }}" rel="next">Next <span aria-hidden="true">&rarr;</span></a>
                @else
                    <span class="pagination-link pagination-step" aria-disabled="true">Next <span aria-hidden="true">&rarr;</span></span>
                @endif
            </li>
        </ul>
    </nav>
@endif
