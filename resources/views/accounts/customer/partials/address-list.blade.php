@if ($addresses->isEmpty())
    <p class="f15-muted">{{ __('f16.addresses.empty') }}</p>
@else
    <div class="f16-addresses-grid">
        @foreach ($addresses as $address)
            @php($regionModel = $regions->firstWhere('identifier', $address->delivery_region_id))
            <article class="f16-address-card @if($address->is_default) is-default @endif">
                <header class="f16-address-card-head">
                    <strong>{{ $address->label ?: $address->governorate }}</strong>
                    @if ($address->is_default)
                        <span class="f16-default-badge">{{ __('f16.addresses.default_badge') }}</span>
                    @endif
                </header>
                <p>{{ $address->recipient_name }} — <bdi dir="ltr">{{ $address->phone }}</bdi></p>
                <p class="f16-meta">
                    {{ $regionModel ? $regionModel->localized('name') : $address->delivery_region_id }} ·
                    {{ $address->governorate }}، {{ $address->street }}، {{ $address->building_identifier }}
                    @if ($address->additional_address) — {{ $address->additional_address }} @endif
                </p>
                @if ($address->delivery_instructions)
                    <p class="f15-hint">{{ $address->delivery_instructions }}</p>
                @endif
                <div class="f16-address-actions">
                    @if (! $address->is_default)
                        <form method="post" action="{{ route('account.addresses.default', $address) }}" data-f16-address-action>
                            @csrf
                            <button type="submit" class="f15-link-gold">{{ __('f16.addresses.set_default') }}</button>
                        </form>
                    @endif
                    <button type="button" class="f15-link-subtle" data-f16-address-edit
                        data-update-url="{{ route('account.addresses.update', $address) }}"
                        data-address="{{ json_encode([
                            'label' => $address->label,
                            'recipient_name' => $address->recipient_name,
                            'phone' => $address->phone,
                            'delivery_region_id' => $address->delivery_region_id,
                            'governorate' => $address->governorate,
                            'street' => $address->street,
                            'building_identifier' => $address->building_identifier,
                            'additional_address' => $address->additional_address,
                            'delivery_instructions' => $address->delivery_instructions,
                            'is_default' => $address->is_default,
                        ]) }}">{{ __('f16.addresses.edit') }}</button>
                    <form method="post" action="{{ route('account.addresses.destroy', $address) }}" data-f16-address-action
                        data-confirm-message="{{ __('f16.addresses.confirm_delete') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="f16-link-danger">{{ __('f16.addresses.delete') }}</button>
                    </form>
                </div>
            </article>
        @endforeach
    </div>
@endif
