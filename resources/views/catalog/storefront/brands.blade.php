<x-layout :title="__('catalog.brands')">
    <h2>{{ __('catalog.brands') }}</h2>
    <ul>
        @foreach ($brands as $brand)
            <li>
                <a href="{{ route('catalog.brand', $brand) }}">{{ $brand->localized('name') }}</a>
            </li>
        @endforeach
    </ul>
    {{ $brands->links() }}
</x-layout>
