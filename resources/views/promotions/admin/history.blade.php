@php
    $tz = config('app.business_timezone', 'Asia/Hebron');
@endphp
<x-admin-layout :title="__('promotional_offers.history')">
    <div class="promo-header">
        <h2>{{ __('promotional_offers.history') }}</h2>
        <a class="promo-btn" href="{{ route('admin.promotional-offers.index') }}">{{ __('promotional_offers.back_to_list') }}</a>
    </div>

    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.date') }}</th>
                <th>{{ __('ui.common.actor') }}</th>
                <th>{{ __('ui.common.name') }}</th>
                <th>{{ __('ui.common.action') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($audits as $audit)
                <tr>
                    <td>{{ $audit->created_at?->copy()->timezone($tz)->format('Y-m-d H:i') }}</td>
                    <td>{{ $audit->actor?->name ?? __('ui.common.system') }}</td>
                    <td>
                        @if ($audit->promotionalOffer)
                            <a href="{{ route('admin.promotional-offers.show', $audit->promotionalOffer) }}">{{ $audit->promotionalOffer->localized('name') }}</a>
                        @else
                            #{{ $audit->promotional_offer_id }}
                        @endif
                    </td>
                    <td>{{ __('promotional_offers.audit_actions.'.$audit->action) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">{{ __('promotional_offers.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    {{ $audits->links() }}
</x-admin-layout>
