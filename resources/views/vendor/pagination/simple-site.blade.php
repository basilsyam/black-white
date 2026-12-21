@if ($paginator->hasPages())
    <nav class="site-pagination" role="navigation" aria-label="{{ __('pagination.navigation') }}">
        <div class="site-pagination-pages">
            @if ($paginator->onFirstPage())
                <span class="site-page is-disabled" aria-disabled="true" aria-label="{{ __('pagination.previous') }}"><span class="site-page-arrow" aria-hidden="true">‹</span></span>
            @else
                <a class="site-page" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous') }}"><span class="site-page-arrow" aria-hidden="true">‹</span></a>
            @endif
            @if ($paginator->hasMorePages())
                <a class="site-page" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next') }}"><span class="site-page-arrow" aria-hidden="true">›</span></a>
            @else
                <span class="site-page is-disabled" aria-disabled="true" aria-label="{{ __('pagination.next') }}"><span class="site-page-arrow" aria-hidden="true">›</span></span>
            @endif
        </div>
    </nav>
@endif
