<x-admin-layout>
    <h2>{{ __('catalog.inventory') }}</h2>
    @can('stock.view_movements')
        <p><a href="{{ route('admin.inventory.history') }}">{{ __('catalog.inventory_history') }}</a></p>
    @endcan

    <form method="get" action="{{ route('admin.inventory.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('catalog.search') }}">
        <button type="submit">{{ __('catalog.filter') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>{{ __('catalog.products') }}</th>
                <th>{{ __('catalog.sku') }}</th>
                <th>{{ __('catalog.stock_quantity') }}</th>
                <th>{{ __('catalog.adjust_stock') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($variants as $variant)
                <tr>
                    <td>{{ $variant->product?->localized('name') }} ({{ $variant->localized('label') }})</td>
                    <td>{{ $variant->sku }}</td>
                    <td>{{ $variant->stock_quantity }}</td>
                    <td>
                        @can('stock.adjust')
                            <form method="post" action="{{ route('admin.inventory.adjust', $variant) }}">
                                @csrf
                                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <select name="movement_type" required>
                                    <option value="addition">{{ __('catalog.movement_types.addition') }}</option>
                                    <option value="reduction">{{ __('catalog.movement_types.reduction') }}</option>
                                    <option value="correction">{{ __('catalog.movement_types.correction') }}</option>
                                </select>
                                <input type="number" name="quantity" min="0" required placeholder="{{ __('catalog.quantity') }}">
                                <input type="text" name="reason" required placeholder="{{ __('catalog.reason') }}">
                                <button type="submit">{{ __('catalog.save') }}</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $variants->links() }}
</x-admin-layout>
