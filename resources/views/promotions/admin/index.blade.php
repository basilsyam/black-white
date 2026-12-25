@php
    $tz = config('app.business_timezone', 'Asia/Hebron');
@endphp
<x-admin-layout :title="__('promotional_offers.title')">
    <div class="promo-header">
        <div>
            <h2>{{ __('promotional_offers.title') }}</h2>
            <p class="promo-muted">{{ __('promotional_offers.subtitle') }}</p>
        </div>
        <div class="promo-actions">
            <a class="promo-btn promo-btn-primary" href="{{ route('admin.promotional-offers.create') }}">{{ __('promotional_offers.create') }}</a>
            @can('reports.view_audit')
                <a class="promo-btn" href="{{ route('admin.promotional-offers.history') }}">{{ __('promotional_offers.history') }}</a>
            @endcan
        </div>
    </div>

    <form class="promo-filter-bar" method="get" action="{{ route('admin.promotional-offers.index') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('catalog.search') }}" maxlength="120">
        <select name="audience" aria-label="{{ __('promotional_offers.fields.audience') }}">
            <option value="">{{ __('ui.common.all') }} — {{ __('promotional_offers.fields.audience') }}</option>
            @foreach (\App\Models\PromotionalOffer::AUDIENCES as $audience)
                <option value="{{ $audience }}" @selected(request('audience') === $audience)>{{ __('promotional_offers.audiences.'.$audience) }}</option>
            @endforeach
        </select>
        <select name="offer_type" aria-label="{{ __('promotional_offers.fields.offer_type') }}">
            <option value="">{{ __('ui.common.all') }} — {{ __('promotional_offers.fields.offer_type') }}</option>
            @foreach (\App\Models\PromotionalOffer::TYPES as $type)
                <option value="{{ $type }}" @selected(request('offer_type') === $type)>{{ __('promotional_offers.types.'.$type) }}</option>
            @endforeach
        </select>
        <select name="status" aria-label="{{ __('promotional_offers.fields.status') }}">
            <option value="">{{ __('ui.common.all') }} — {{ __('promotional_offers.fields.status') }}</option>
            @foreach (['draft', 'active', 'scheduled', 'paused', 'expired'] as $state)
                <option value="{{ $state }}" @selected(request('status') === $state)>{{ __('promotional_offers.statuses.'.$state) }}</option>
            @endforeach
        </select>
        <button type="submit" class="promo-btn">{{ __('catalog.filter') }}</button>
    </form>

    @if ($offers->isEmpty())
        <p class="promo-empty">{{ __('promotional_offers.empty') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.common.name') }}</th>
                    <th>{{ __('promotional_offers.fields.audience') }}</th>
                    <th>{{ __('promotional_offers.fields.offer_type') }}</th>
                    <th>{{ __('promotional_offers.fields.status') }}</th>
                    <th>{{ __('promotional_offers.fields.starts_at') }}</th>
                    <th>{{ __('promotional_offers.fields.ends_at') }}</th>
                    <th>{{ __('ui.common.action') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($offers as $offer)
                    @php($displayState = $offer->displayStatus())
                    <tr>
                        <td>
                            <a href="{{ route('admin.promotional-offers.show', $offer) }}">
                                <strong>{{ $offer->localized('name') }}</strong>
                            </a>
                        </td>
                        <td>
                            <span class="promo-badge promo-badge-{{ $offer->audience }}">{{ __('promotional_offers.audiences.'.$offer->audience) }}</span>
                        </td>
                        <td>{{ __('promotional_offers.types.'.$offer->offer_type) }}</td>
                        <td>
                            <span class="promo-badge promo-badge-status-{{ $displayState }}">{{ __('promotional_offers.statuses.'.$displayState) }}</span>
                        </td>
                        <td>{{ $offer->starts_at ? $offer->starts_at->copy()->timezone($tz)->format('Y-m-d H:i') : '—' }}</td>
                        <td>{{ $offer->ends_at ? $offer->ends_at->copy()->timezone($tz)->format('Y-m-d H:i') : '—' }}</td>
                        <td class="promo-row-actions">
                            <a href="{{ route('admin.promotional-offers.show', $offer) }}">{{ __('ui.common.details') }}</a>
                            <a href="{{ route('admin.promotional-offers.edit', $offer) }}">{{ __('catalog.edit') }}</a>
                            @if ($offer->status !== 'active')
                                <form method="post" action="{{ route('admin.promotional-offers.activate', $offer) }}" data-confirm-message="{{ __('promotional_offers.confirm_activate') }}">
                                    @csrf
                                    <input type="hidden" name="version" value="{{ $offer->version }}">
                                    <button type="submit" class="promo-link-btn">{{ __('promotional_offers.activate') }}</button>
                                </form>
                            @else
                                <form method="post" action="{{ route('admin.promotional-offers.pause', $offer) }}" data-confirm-message="{{ __('promotional_offers.confirm_pause') }}">
                                    @csrf
                                    <input type="hidden" name="version" value="{{ $offer->version }}">
                                    <button type="submit" class="promo-link-btn promo-link-danger">{{ __('promotional_offers.pause') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $offers->links() }}
    @endif
</x-admin-layout>
