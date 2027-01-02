<p data-offer-command-feedback role="status" aria-live="polite" class="bw-alert" hidden data-saved="{{ __('f07.saved') }}" data-error="{{ __('ui.common.error') }}"></p>
<x-data-table>
    <x-slot:head>
        <tr>
            <th>{{ __('ui.common.id') }}</th>
            <th>{{ __('catalog.name_ar') }}</th>
            <th>{{ __('pricing.scope_type') }}</th>
            <th>{{ __('pricing.amount') }}</th>
            <th>{{ __('f07.placement') }}</th>
            <th>{{ __('media.starts_at') }} / {{ __('media.ends_at') }}</th>
            <th>{{ __('ui.common.status') }}</th>
            <th>{{ __('f07.actions') }}</th>
        </tr>
    </x-slot:head>
    @forelse ($offers as $offer)
        <tr>
            <td class="bw-col-nowrap">#{{ $offer->id }}</td>
            <td><strong>{{ $offer->localized('name') }}</strong></td>
            <td class="bw-col-nowrap">{{ __("pricing.scopes.{$offer->scope_type}") }}</td>
            <td>
                @foreach(['retail','wholesale'] as $aud)
                    @if($offer->{$aud.'_enabled'})
                        <div class="bw-col-nowrap">
                            {{ __('pricing.'.$aud.'_offer') }}:
                            <bdi dir="ltr">{{ \App\Support\Money::fromAgorot($offer->{$aud.'_value'}) }} {{ $offer->{$aud.'_method'} === 'percentage' ? '%' : '₪' }}</bdi>
                        </div>
                    @endif
                @endforeach
            </td>
            <td class="bw-col-nowrap">{{ __('f07.'.$offer->placement) }}</td>
            <td class="bw-col-nowrap">
                @foreach(['retail','wholesale'] as $aud)
                    @if($offer->{$aud.'_enabled'})
                        <div>
                            <small class="f15-muted">{{ __('pricing.'.$aud.'_offer') }}:</small>
                            <bdi dir="ltr">{{ \App\Support\BusinessTime::formatLocal($offer->{$aud.'_starts_at'}) }} → {{ \App\Support\BusinessTime::formatLocal($offer->{$aud.'_ends_at'}) }}</bdi>
                        </div>
                    @endif
                @endforeach
            </td>
            <td data-offer-status>
                <x-status-badge :status="$offer->displayStatus()" :label="__('f07.'.$offer->displayStatus())" />
            </td>
            <td class="bw-col-nowrap">
                <div style="display:flex; gap:.35rem; flex-wrap:wrap;">
                    <a href="{{ route('admin.offers.show', $offer) }}" class="cu04-btn-ghost">{{ __('catalog.view') }}</a>
                    <a href="{{ route('admin.offers.edit', $offer) }}" class="cu04-btn-ghost">{{ __('catalog.edit') }}</a>
                    <form method="post" action="{{ route('admin.offers.duplicate', $offer) }}" data-offer-command data-no-pending style="display:inline;">
                        @csrf
                        <button type="submit" class="cu04-btn-ghost">{{ __('f07.copy') }}</button>
                    </form>
                    @if($offer->status !== 'draft')
                        <form method="post" action="{{ route($offer->status === 'active' ? 'admin.offers.stop' : 'admin.offers.resume', $offer) }}" data-offer-command data-no-pending @if($offer->status === 'active') data-confirm="{{ __('f07.confirm_stop') }}" @endif style="display:inline;">
                            @csrf
                            <input type="hidden" name="version" value="{{ $offer->version }}">
                            <button type="submit" class="cu04-btn-ghost">{{ $offer->status === 'active' ? __('pricing.stop') : __('f07.resume') }}</button>
                        </form>
                    @endif
                </div>
            </td>
        </tr>
    @empty
        <tr>
            <td colspan="8" class="f15-muted">{{ __('f07.empty_offers') }}</td>
        </tr>
    @endforelse
</x-data-table>

<div style="margin-top:1rem;">
    {{ $offers->links() }}
</div>
