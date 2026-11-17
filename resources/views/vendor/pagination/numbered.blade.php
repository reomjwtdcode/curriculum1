{{-- Numbered pagination, registered in AppServiceProvider. Plain ?page= links keep catalog JS paging working. --}}
@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagination">
        <p class="pagination-summary">
            Showing <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> of <strong>{{ $paginator->total() }}</strong>
        </p>
        <p class="pagination-compact">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</p>
        <ul class="pagination-list">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pagination-link pagination-step" aria-disabled="true">
                        <span aria-hidden="true">&larr;</span> Previous
                    </span>
                @else
                    <a class="pagination-link pagination-step" href="{{ $paginator->previousPageUrl() }}" rel="prev">
                        <span aria-hidden="true">&larr;</span> Previous
                    </a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="pagination-number"><span class="pagination-gap" aria-hidden="true">…</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li class="pagination-number">
                            @if ($page == $paginator->currentPage())
                                <span class="pagination-link is-current" aria-current="page"><span class="sr-only">Page </span>{{ $page }}</span>
                            @else
                                <a class="pagination-link" href="{{ $url }}"><span class="sr-only">Page </span>{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a class="pagination-link pagination-step" href="{{ $paginator->nextPageUrl() }}" rel="next">
                        Next <span aria-hidden="true">&rarr;</span>
                    </a>
                @else
                    <span class="pagination-link pagination-step" aria-disabled="true">
                        Next <span aria-hidden="true">&rarr;</span>
                    </span>
                @endif
            </li>
        </ul>
    </nav>
@endif
