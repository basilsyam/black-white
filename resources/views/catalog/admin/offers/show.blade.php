<x-admin-layout :title="$offer->localized('name').' — '.__('pricing.offers')">
    <section class="cu04-page" data-offer-show-root data-url="{{ route('admin.offers.show', $offer) }}">
        @include('catalog.admin.offers.partials.show-content')
    </section>
</x-admin-layout>
