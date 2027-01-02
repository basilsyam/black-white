<x-f16-account-shell :title="__('loyalty.my_points')" active-tab="points" :partial="$partial ?? false">
    <div class="f16-hero">
        <h1>{{ __('loyalty.my_points') }}</h1>
        <p class="f16-hero-sub">{{ __('loyalty.customer.subtitle') }}</p>
    </div>

    <div class="f16-stats" aria-label="{{ __('loyalty.summary_label') }}">
        <div class="f16-stat-card is-highlight">
            <span class="f16-stat-label">{{ __('loyalty.fields.current_balance') }}</span>
            <strong class="f16-stat-value">{{ number_format($account->balance_points) }}</strong>
        </div>
        <div class="f16-stat-card">
            <span class="f16-stat-label">{{ __('loyalty.fields.total_earned') }}</span>
            <strong class="f16-stat-value">{{ number_format($account->total_earned_points) }}</strong>
        </div>
        <div class="f16-stat-card">
            <span class="f16-stat-label">{{ __('loyalty.fields.total_used') }}</span>
            <strong class="f16-stat-value">{{ number_format($account->total_used_points) }}</strong>
        </div>
        <div class="f16-stat-card">
            <span class="f16-stat-label">{{ __('loyalty.fields.total_reversed') }}</span>
            <strong class="f16-stat-value">{{ number_format($account->total_reversed_points) }}</strong>
        </div>
    </div>

    @if ($account->pending_settlement_points > 0)
        <x-alert type="warning">
            {{ __('loyalty.customer.pending_settlement_notice', ['points' => number_format($account->pending_settlement_points)]) }}
        </x-alert>
    @endif

    <section class="f16-box">
        <p class="f15-hint">
            {{ __('loyalty.customer.earn_notice', ['rate' => $setting->points_per_ils]) }}
        </p>
    </section>

    <section class="f16-box">
        <header class="f16-box-header">
            <h2>{{ __('loyalty.ledger.title') }}</h2>
        </header>

        @if ($movements->isEmpty())
            <div class="f16-empty">
                <p>{{ __('loyalty.ledger.empty') }}</p>
            </div>
        @else
            <x-data-table>
                <x-slot:head>
                    <tr>
                        <th>{{ __('loyalty.fields.date') }}</th>
                        <th>{{ __('loyalty.fields.movement_type') }}</th>
                        <th>{{ __('loyalty.fields.reference') }}</th>
                        <th>{{ __('loyalty.fields.points') }}</th>
                        <th>{{ __('loyalty.fields.balance_after') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($movements as $movement)
                    <tr>
                        <td class="bw-col-nowrap">{{ $movement->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</td>
                        <td>{{ __('loyalty.movement_types.' . $movement->movement_type) }}</td>
                        <td class="bw-col-nowrap">
                            @if ($movement->order)
                                <bdi dir="ltr">{{ $movement->order->order_number }}</bdi>
                            @elseif ($movement->reference && ! in_array($movement->movement_type, ['manual_add', 'manual_deduct'], true))
                                <bdi dir="ltr">{{ $movement->reference }}</bdi>
                            @else
                                —
                            @endif
                        </td>
                        <td class="bw-col-nowrap">
                            <bdi dir="ltr" style="font-weight: 700; color: {{ $movement->points_delta >= 0 ? '#16a34a' : '#dc2626' }};">
                                {{ $movement->points_delta >= 0 ? '+' . number_format($movement->points_delta) : number_format($movement->points_delta) }}
                            </bdi>
                        </td>
                        <td class="bw-col-nowrap"><bdi dir="ltr">{{ number_format($movement->balance_after) }}</bdi></td>
                    </tr>
                @endforeach
            </x-data-table>

            <div style="margin-top: 1rem;">
                {{ $movements->links() }}
            </div>
        @endif
    </section>
</x-f16-account-shell>
