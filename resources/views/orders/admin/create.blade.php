<x-admin-layout>
    <h2>{{ __('order.workflow.manual_order') }}</h2>
    <form method="post" action="{{ route('admin.orders.store') }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <select name="source" required>
            <option value="whatsapp">{{ __('ui.common.whatsapp') }}</option>
            <option value="phone">{{ __('ui.common.phone') }}</option>
            <option value="manual_online">{{ __('ui.common.manual_online') }}</option>
        </select>
        <select name="language" required>
            <option value="ar">العربية</option>
            <option value="en">{{ __('ui.common.english') }}</option>
            <option value="he">עברית</option>
        </select>
        <input name="full_name" placeholder="{{ __('order.full_name') }}" required>
        <input name="country_calling_code" value="+970" required>
        <input name="phone" placeholder="{{ __('order.phone') }}" required>
        <select name="delivery_region_id" required>
            @foreach ($regions as $region)
                <option value="{{ $region->identifier }}">{{ $region->localized('name') }} ({{ \App\Support\Money::fromAgorot($region->delivery_fee_agorot) }} ILS)</option>
            @endforeach
        </select>
        <input name="governorate" placeholder="{{ __('ui.common.governorate') }}" required>
        <input name="street" placeholder="{{ __('ui.common.street') }}" required>
        <input name="building_identifier" placeholder="{{ __('ui.common.building') }}" required>
        <select name="wholesale_account_id">
            <option value=""> {{ __('ui.common.retail') }}</option>
            @foreach ($merchants as $m)
                <option value="{{ $m->id }}">{{ $m->name }} ({{ $m->username }})</option>
            @endforeach
        </select>
        <fieldset>
            <legend>{{ __('order.product') }}</legend>
            <select name="lines[0][variant_id]" required>
                @foreach ($variants as $v)
                    <option value="{{ $v->id }}">{{ $v->product?->localized('name') }} - {{ $v->localized('label') }} ({{ $v->sku }})</option>
                @endforeach
            </select>
            <input type="number" name="lines[0][quantity]" value="1" min="1" required>
        </fieldset>
        <label><input type="checkbox" name="send_initial_receipt" value="1"> {{ __('ui.common.send_initial_whatsapp_receipt') }}</label>
        @can('orders.confirm')
            <label><input type="checkbox" name="confirm_now" value="1"> {{ __('order.workflow.confirm_order') }}</label>
        @endcan
        <button type="submit">{{ __('order.save') }}</button>
    </form>
</x-admin-layout>
