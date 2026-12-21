@props(['paginator', 'section', 'params' => []])
@if($paginator->lastPage() > 1)
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $pageParam = $section.'_page';
        $window = collect([1, $current - 1, $current, $current + 1, $last])
            ->filter(fn ($p) => $p >= 1 && $p <= $last)
            ->unique()
            ->sort()
            ->values();
        $pageUrl = fn (int $p) => route('home', array_merge(request()->query(), $params, [$pageParam => $p]));
    @endphp
    <nav class="site-pagination" aria-label="{{ __('f08.perfumes.page_label', ['page' => $current, 'last' => $last]) }}">
        <p class="site-pagination-summary">{{ __('pagination.range', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</p>
        <div class="site-pagination-pages">
        @if($current > 1)
            <a class="site-page" href="{{ $pageUrl($current - 1) }}" data-home-page="{{ $current - 1 }}" aria-label="{{ __('f08.perfumes.previous_page') }}"><span class="site-page-arrow" aria-hidden="true">‹</span></a>
        @else
            <span class="site-page is-disabled" aria-disabled="true"><span class="site-page-arrow" aria-hidden="true">‹</span></span>
        @endif

        @php($prev = null)
        @foreach($window as $page)
            @if($prev !== null && $page - $prev > 1)
                <span class="site-page-ellipsis" aria-hidden="true">…</span>
            @endif
            @if($page === $current)
                <span class="site-page is-current" aria-current="page">{{ $page }}</span>
            @else
                <a class="site-page" href="{{ $pageUrl($page) }}" data-home-page="{{ $page }}" aria-label="{{ __('pagination.page', ['page' => $page]) }}">{{ $page }}</a>
            @endif
            @php($prev = $page)
        @endforeach

        @if($current < $last)
            <a class="site-page" href="{{ $pageUrl($current + 1) }}" data-home-page="{{ $current + 1 }}" aria-label="{{ __('f08.perfumes.next_page') }}"><span class="site-page-arrow" aria-hidden="true">›</span></a>
        @else
            <span class="site-page is-disabled" aria-disabled="true"><span class="site-page-arrow" aria-hidden="true">›</span></span>
        @endif
        </div>
    </nav>
@endif
