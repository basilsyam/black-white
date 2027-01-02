<x-admin-layout>
    <div class="cu04-header-bar">
        <h2>{{ __('catalog.inventory_history') }}</h2>
        <a class="promo-btn" href="{{ route('admin.inventory.index') }}">{{ __('catalog.inventory') }}</a>
    </div>

    <form method="get" action="{{ route('admin.inventory.history') }}" style="display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; margin-block-end:1rem;">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('cu04.search') }}">
        <select name="movement_type">
            <option value="">{{ __('catalog.movement_type') }}</option>
            @foreach(['addition', 'reduction', 'correction'] as $mt)
                <option value="{{ $mt }}" @selected(request('movement_type') === $mt)>{{ __("catalog.movement_types.{$mt}") }}</option>
            @endforeach
        </select>
        <select name="source">
            <option value="">{{ __('cu04.source') }}</option>
            <option value="manual" @selected(request('source') === 'manual')>{{ __('catalog.source_manual') }}</option>
            <option value="order" @selected(request('source') === 'order')>{{ __('catalog.source_order') }}</option>
            <option value="excel" @selected(request('source') === 'excel')>{{ __('catalog.source_excel') }}</option>
        </select>
        <select name="user_id">
            <option value="">{{ __('ui.common.user') }}</option>
            @foreach($actors as $actor)
                <option value="{{ $actor->id }}" @selected((int) request('user_id') === $actor->id)>{{ $actor->name }}</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ request('date_from') }}">
        <input type="date" name="date_to" value="{{ request('date_to') }}">
        <button type="submit" class="promo-btn">{{ __('catalog.filter') }}</button>
        <a href="{{ route('admin.inventory.history') }}" class="promo-btn">{{ __('catalog.reset_filters') }}</a>
    </form>

    <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.common.id') }}</th>
                    <th>{{ __('catalog.products') }}</th>
                    <th>{{ __('catalog.sku') }}</th>
                    <th>{{ __('catalog.movement_type') }}</th>
                    <th>{{ __('ui.common.prev') }}</th>
                    <th>{{ __('ui.common.delta') }}</th>
                    <th>{{ __('ui.common.result') }}</th>
                    <th>{{ __('catalog.reason') }}</th>
                    <th>{{ __('ui.common.user') }}</th>
                    <th>{{ __('ui.common.utc') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($movements as $movement)
                    @php
                        $isAdd = $movement->movement_type === 'addition' || str_contains($movement->movement_type, 'restoration');
                        $isSub = $movement->movement_type === 'reduction' || str_contains($movement->movement_type, 'deduction');
                        $badgeClass = $isAdd ? 'cu04-badge--visible' : ($isSub ? 'cu04-badge--hidden' : 'cu04-badge--scheduled');
                    @endphp
                    <tr>
                        <td>#{{ $movement->id }}</td>
                        <td>{{ $movement->product?->localized('name') }} @if($movement->variant) ({{ $movement->variant->localized('label') }}) @endif</td>
                        <td dir="ltr">{{ $movement->variant?->sku }}</td>
                        <td><span class="cu04-badge {{ $badgeClass }}">{{ __("catalog.movement_types.{$movement->movement_type}") }}</span></td>
                        <td>{{ $movement->previous_quantity }}</td>
                        <td dir="ltr">{{ $movement->quantity_change > 0 ? '+'.$movement->quantity_change : $movement->quantity_change }}</td>
                        <td><strong>{{ $movement->resulting_quantity }}</strong></td>
                        <td>
                            @if(mb_strlen((string) $movement->reason) > 45)
                                <details>
                                    <summary style="cursor:pointer;">{{ \Illuminate\Support\Str::limit($movement->reason, 45) }}</summary>
                                    <small>{{ $movement->reason }}</small>
                                </details>
                            @else
                                {{ $movement->reason }}
                            @endif
                            @if($movement->order)
                                <div><small>#{{ $movement->order->order_number }}</small></div>
                            @endif
                        </td>
                        <td>{{ $movement->user?->name ?? '—' }}</td>
                        <td dir="ltr">{{ $movement->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $movements->links() }}
</x-admin-layout>
