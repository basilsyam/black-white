<x-layout :title="__('info.'.$page.'.title')" :seo-metadata="app(\App\Support\StorefrontSeo::class)->infoMetadata($page)">
    @php $content = __('info.'.$page); $storeLinks = app(\App\Support\StorefrontLinks::class); @endphp
    <article class="info-page {{ $page === 'contact' ? 'contact-page' : '' }}">
        <h1>{{ $content['title'] }}</h1>
        @if ($page === 'contact')
            <p class="contact-intro">{{ __('footer.intro') }}</p>
        @elseif (!empty($content['intro']))
            <p class="info-intro">{{ $content['intro'] }}</p>
        @endif
        @if (count($content['sections']) > 1)
            <nav aria-label="{{ $content['title'] }}">
                @foreach ($content['sections'] as $index => $section)
                    <a href="#section-{{ $index }}">{{ $section[0] }}</a>
                @endforeach
            </nav>
        @endif
        @foreach ($content['sections'] as $index => $section)
            <section id="section-{{ $index }}">
                <h2>{{ $section[0] }}</h2>
                @if (!empty($section[1]))
                    <p>{{ $section[1] }}</p>
                @endif
                @if (!empty($section[2]) && is_array($section[2]))
                    <ul>
                        @foreach ($section[2] as $bullet)
                            <li>{{ $bullet }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
        @if (!empty($content['closing']))
            <p class="info-closing">{{ $content['closing'] }}</p>
        @endif
        @if ($page === 'contact')
            <div class="contact-grid">
                @if ($storeLinks->get('whatsapp'))
                    <a class="contact-card" href="https://wa.me/{{ ltrim($storeLinks->get('whatsapp'), '+') }}" rel="noopener noreferrer" target="_blank">
                        <x-f01-icon name="whatsapp" />
                        <span><strong>{{ __('footer.whatsapp') }}</strong><small>{{ __('info.customer_service') }}</small></span>
                    </a>
                @endif
                @if ($storeLinks->get('instagram'))
                    <a class="contact-card" href="{{ $storeLinks->get('instagram') }}" rel="noopener noreferrer" target="_blank">
                        <x-f01-icon name="instagram" />
                        <span><strong>{{ __('footer.instagram') }}</strong><small>{{ __('info.customer_service') }}</small></span>
                    </a>
                @endif
                @if ($storeLinks->get('facebook'))
                    <a class="contact-card" href="{{ $storeLinks->get('facebook') }}" rel="noopener noreferrer" target="_blank">
                        <x-f01-icon name="facebook" />
                        <span><strong>{{ __('footer.facebook') }}</strong><small>{{ __('info.customer_service') }}</small></span>
                    </a>
                @endif
            </div>
        @endif
    </article>
</x-layout>
