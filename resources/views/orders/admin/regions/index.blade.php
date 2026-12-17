<x-admin-layout>
    <h2>{{ __('order.delivery_regions') }}</h2>
    @foreach ($regions as $region)
        <form method="post" action="{{ route('admin.delivery-regions.update', $region) }}">
            @csrf
            @method('PATCH')
            @foreach (['ar', 'en', 'he'] as $loc)
                <label>{{ __("order.name_$loc") }} <input name="name_{{ $loc }}" value="{{ $region->{"name_$loc"} }}" required></label>
            @endforeach
            <label>{{ __('order.delivery_fee') }} <input name="delivery_fee" value="{{ \App\Support\Money::fromAgorot($region->delivery_fee_agorot) }}" required></label>
            <label><input type="checkbox" name="is_active" value="1" @checked($region->is_active)> {{ __('order.active') }}</label>
            <label>{{ __('order.sort_order') }} <input type="number" name="sort_order" value="{{ $region->sort_order }}"></label>
            <button>{{ __('order.save') }}</button>
        </form>
    @endforeach
</x-admin-layout>
