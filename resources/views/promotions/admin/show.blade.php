@php
    $tz = config('app.business_timezone', 'Asia/Hebron');
    $displayState = $offer->displayStatus();
@endphp
<x-admin-layout :title="$offer->localized('name')">
    <div class="promo-header">
        <div>
            <h2>{{ $offer->localized('name') }}</h2>
            <p class="promo-badges">
                <span class="promo-badge promo-badge-{{ $offer->audience }}">{{ __('promotional_offers.audiences.'.$offer->audience) }}</span>
                <span class="promo-badge">{{ __('promotional_offers.types.'.$offer->offer_type) }}</span>
                <span class="promo-badge promo-badge-status-{{ $displayState }}">{{ __('promotional_offers.statuses.'.$displayState) }}</span>
            </p>
        </div>
        <div class="promo-actions">
            <a class="promo-btn" href="{{ route('admin.promotional-offers.index') }}">{{ __('promotional_offers.back_to_list') }}</a>
            <a class="promo-btn promo-btn-primary" href="{{ route('admin.promotional-offers.edit', $offer) }}">{{ __('catalog.edit') }}</a>
            @if ($offer->status !== 'active')
                <form method="post" action="{{ route('admin.promotional-offers.activate', $offer) }}" data-confirm-message="{{ __('promotional_offers.confirm_activate') }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $offer->version }}">
                    <button type="submit" class="promo-btn">{{ __('promotional_offers.activate') }}</button>
                </form>
            @else
                <form method="post" action="{{ route('admin.promotional-offers.pause', $offer) }}" data-confirm-message="{{ __('promotional_offers.confirm_pause') }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $offer->version }}">
                    <button type="submit" class="promo-btn promo-btn-danger">{{ __('promotional_offers.pause') }}</button>
                </form>
            @endif
        </div>
    </div>

    <section class="promo-card promo-preview-card">
        <h3>{{ __('promotional_offers.live_preview_title') }}</h3>
        <p><strong>{{ $summary['headline'] }}</strong></p>
        <ul>
            @foreach ($summary['bullets'] as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
    </section>

    <section class="promo-card">
        <h3>{{ __('promotional_offers.sections.identity') }}</h3>
        <div class="promo-grid-3">
            @foreach (['ar', 'en', 'he'] as $loc)
                <div>
                    <h4>{{ __('promotional_offers.fields.name_'.$loc) }}</h4>
                    <p><bdi>{{ $offer->{'name_'.$loc} }}</bdi></p>
                    <h4>{{ __('promotional_offers.fields.description_'.$loc) }}</h4>
                    <p><bdi>{{ $offer->{'description_'.$loc} }}</bdi></p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="promo-card">
        <h3>{{ __('promotional_offers.sections.audit') }}</h3>
        @if ($offer->audits->isEmpty())
            <p class="promo-muted">—</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('ui.common.date') }}</th>
                        <th>{{ __('ui.common.actor') }}</th>
                        <th>{{ __('ui.common.action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($offer->audits as $audit)
                        <tr>
                            <td>{{ $audit->created_at?->copy()->timezone($tz)->format('Y-m-d H:i') }}</td>
                            <td>{{ $audit->actor?->name ?? __('ui.common.system') }}</td>
                            <td>{{ __('promotional_offers.audit_actions.'.$audit->action) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-admin-layout>
