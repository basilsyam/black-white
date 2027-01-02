<x-admin-layout>
    <h2>{{ __('cu03.classifications.title') }}</h2>
    <section class="admin-panel" style="margin-block-end:1.25rem;">
        <h3>{{ __('cu03.classifications.add_group') }}</h3>
        <form method="post" action="{{ route('admin.classifications.groups.store') }}" style="display:flex; gap:.5rem; flex-wrap:wrap;">
            @csrf
            <input name="name_en" placeholder="{{ __('catalog.name_en') }}" required>
            <input name="name_ar" placeholder="{{ __('catalog.name_ar') }}">
            <input name="name_he" placeholder="{{ __('catalog.name_he') }}">
            <input name="aliases" placeholder="aliases (comma separated)">
            <button type="submit" class="promo-btn promo-btn-primary">{{ __('catalog.save') }}</button>
        </form>
    </section>

    @foreach ($groups as $group)
        <section class="admin-panel" style="margin-block-end:1rem;">
            <h3>{{ $group->localized('name') }} <small>({{ $group->code }})</small></h3>
            <ul>
                @foreach ($group->values as $val)
                    <li>{{ $val->localized('name') }} ({{ $val->code }})</li>
                @endforeach
            </ul>
            <form method="post" action="{{ route('admin.classifications.values.store', $group) }}" style="display:flex; gap:.5rem; flex-wrap:wrap; margin-block-start:.75rem;">
                @csrf
                <input name="name_en" placeholder="{{ __('catalog.name_en') }}" required>
                <input name="name_ar" placeholder="{{ __('catalog.name_ar') }}">
                <input name="name_he" placeholder="{{ __('catalog.name_he') }}">
                <input name="aliases" placeholder="aliases">
                <button type="submit" class="promo-btn">{{ __('cu03.classifications.add_value') }}</button>
            </form>
        </section>
    @endforeach
</x-admin-layout>
