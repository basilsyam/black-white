@props(['items', 'paginator', 'gender' => 'men', 'perPage' => 12])
<section class="f02-section f09-perfumes" data-f09-section data-url="{{ route('catalog.home_perfumes') }}" data-gender="{{ $gender }}" data-page="{{ $paginator->currentPage() }}" data-per-page="{{ $perPage }}" data-error="{{ __('ui.common.error') }}" aria-labelledby="home-perfumes-gender">
    <div class="f09-header">
        <h2 id="home-perfumes-gender">{{ __('f08.perfumes.title') }}</h2>
        <div class="f09-genders" role="group" aria-label="{{ __('f08.perfumes.gender_label') }}">
            @foreach(['men', 'women', 'unisex'] as $option)
                <button type="button"
                    class="f09-gender-btn"
                    data-f09-gender="{{ $option }}"
                    aria-label="{{ __('f08.perfumes.genders.'.$option) }}"
                    title="{{ __('f08.perfumes.genders.'.$option) }}"
                    aria-pressed="{{ $gender === $option ? 'true' : 'false' }}">
                    <img
                        src="{{ asset('media/filters/gender/'.$option.'-240.webp') }}"
                        srcset="{{ asset('media/filters/gender/'.$option.'-240.webp') }} 240w, {{ asset('media/filters/gender/'.$option.'-480.webp') }} 480w"
                        sizes="(max-width: 767px) 84px, 132px"
                        alt="{{ __('f08.perfumes.genders.'.$option) }}"
                        width="240"
                        height="240"
                        loading="lazy"
                        decoding="async">
                </button>
            @endforeach
        </div>
        <a href="{{ route('catalog.perfumes', ['gender' => $gender]) }}" class="f02-all f09-view-all" data-f09-view-all>{{ __('f08.perfumes.view_all') }} <span aria-hidden="true">↗</span></a>
    </div>
    <div class="f08-status" data-f09-status role="status" aria-live="polite" hidden></div>
    <div data-f09-grid>
        <x-home-perfumes-grid :items="$items" :paginator="$paginator" :gender="$gender" :per-page="$perPage" />
    </div>
</section>
