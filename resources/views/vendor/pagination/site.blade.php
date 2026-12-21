@if ($paginator->hasPages())
    <nav class="site-pagination" role="navigation" aria-label="{{ __('pagination.navigation') }}">
        <p class="site-pagination-summary">{{ __('pagination.range', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</p>
        <div class="site-pagination-pages">
            @if ($paginator->onFirstPage())
                <span class="site-page is-disabled" aria-disabled="true" aria-label="{{ __('pagination.previous') }}"><span class="site-page-arrow" aria-hidden="true">‹</span></span>
            @else
                <a class="site-page" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous') }}"><span class="site-page-arrow" aria-hidden="true">‹</span></a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="site-page-ellipsis" aria-hidden="true">{{ $element }}</span>
                @else
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span class="site-page is-current" aria-current="page">{{ $page }}</span>
                        @else
                            <a class="site-page" href="{{ $url }}" aria-label="{{ __('pagination.page', ['page' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a class="site-page" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next') }}"><span class="site-page-arrow" aria-hidden="true">›</span></a>
            @else
                <span class="site-page is-disabled" aria-disabled="true" aria-label="{{ __('pagination.next') }}"><span class="site-page-arrow" aria-hidden="true">›</span></span>
            @endif
        </div>
    </nav>
@endif
