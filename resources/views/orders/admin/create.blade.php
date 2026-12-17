<x-admin-layout>
    <h2>{{ __('order.workflow.manual_order') }}</h2>
    <form method="post" action="{{ route('admin.orders.store') }}">
        @csrf
        <select name="source" required>
            <option value="whatsapp">WhatsApp</option>
            <option value="phone">Phone</option>
            <option value="manual_online">Manual Online</option>
        </select>
        <select name="language" required>
            <option value="ar">العربية</option>
            <option value="en">English</option>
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
        <input name="governorate" placeholder="Governorate" required>
        <input name="street" placeholder="Street" required>
        <input name="building_identifier" placeholder="Building" required>
        <select name="wholesale_account_id">
            <option value="">Retail Customer</option>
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
        <label><input type="checkbox" name="send_initial_receipt" value="1"> Send Initial WhatsApp Receipt</label>
        @can('orders.confirm')
            <label><input type="checkbox" name="confirm_now" value="1"> {{ __('order.workflow.confirm_order') }}</label>
        @endcan
        <button type="submit">{{ __('order.save') }}</button>
    </form>
</x-admin-layout>
