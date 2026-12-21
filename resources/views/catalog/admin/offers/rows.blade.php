    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.id') }}</th>
                <th>{{ __('catalog.name_ar') }}</th>
                <th>{{ __('pricing.collection_type') }}</th>
                <th>{{ __('pricing.scope_type') }}</th>
                <th>{{ __('pricing.amount') }}</th>
                <th>{{ __('f07.placement') }}</th>
                <th>{{ __('media.starts_at') }} / {{ __('media.ends_at') }}</th>
                <th>{{ __('ui.common.status') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($offers as $offer)
                <tr>
                    <td>{{ $offer->id }}</td>
                    <td>{{ $offer->localized('name') }}</td>
                    <td>{{ __("pricing.collections.{$offer->collection_type}") }}</td>
                    <td>{{ __("pricing.scopes.{$offer->scope_type}") }}</td>
                    <td>@foreach(['retail','wholesale'] as $aud)@if($offer->{$aud.'_enabled'})<p>{{ __('pricing.'.$aud.'_offer') }}: {{ __('pricing.methods.'.$offer->{$aud.'_method'}) }} <bdi>{{ \App\Support\Money::fromAgorot($offer->{$aud.'_value'}) }} {{ $offer->{$aud.'_method'} === 'percentage' ? '%' : '₪' }}</bdi></p>@endif @endforeach</td>
                    <td>{{ __('f07.'.$offer->placement) }}</td>
                    <td>@foreach(['retail','wholesale'] as $aud)@if($offer->{$aud.'_enabled'})<p>{{ __('pricing.'.$aud.'_offer') }}: <bdi>{{ $offer->{$aud.'_starts_at'}?->timezone('Asia/Hebron')->format('Y-m-d H:i') ?? '—' }} / {{ $offer->{$aud.'_ends_at'}?->timezone('Asia/Hebron')->format('Y-m-d H:i') ?? '—' }}</bdi></p>@endif @endforeach</td>
                    <td data-offer-status>{{ __('f07.'.$offer->displayStatus()) }}</td>
                    <td>
                        <a href="{{ route('admin.offers.show', $offer) }}">{{ __('catalog.view') }}</a>
                        <a href="{{ route('admin.offers.edit', $offer) }}">{{ __('catalog.edit') }}</a>
                        <form method="post" action="{{ route('admin.offers.duplicate', $offer) }}" data-offer-command>@csrf<button type="submit">{{ __('f07.copy') }}</button></form>
                        @if($offer->status !== 'draft')
                            <form method="post" action="{{ route($offer->status === 'active' ? 'admin.offers.stop' : 'admin.offers.resume', $offer) }}" data-offer-command>@csrf<input type="hidden" name="version" value="{{ $offer->version }}"><button type="submit">{{ $offer->status === 'active' ? __('pricing.stop') : __('f07.resume') }}</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $offers->links() }}
    <p data-offer-command-feedback role="status" aria-live="polite" data-saved="{{ __('f07.saved') }}" data-error="{{ __('ui.common.error') }}"></p>

