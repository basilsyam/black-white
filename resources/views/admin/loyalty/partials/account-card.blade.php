@php
    $loyaltyService = app(\App\Services\LoyaltyPointsService::class);
    $loyaltyAudience = $loyaltyService->resolveUserAudience($accountUser);
    $canViewLoyalty = $loyaltyAudience === 'wholesale'
        ? auth()->user()?->can('loyalty.view_wholesale')
        : auth()->user()?->can('loyalty.view_retail');
    $loyaltyAccount = $canViewLoyalty && $loyaltyAudience !== null
        ? $loyaltyService->ensureAccountForUser($accountUser)
        : null;
@endphp

@if ($loyaltyAccount)
    <section class="cu04-card" style="margin-top: 1rem; border-color: var(--gold, #c59b43);">
        <header style="display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:.75rem;">
            <h3 style="margin:0;">{{ __('loyalty.nav_title') }}</h3>
            <a href="{{ route('admin.loyalty.index', ['q' => $accountUser->username ?? $accountUser->name]) }}" class="cu04-btn-ghost">
                {{ __('loyalty.actions.manage_in_loyalty') }}
            </a>
        </header>
        <div class="cu04-kpi-grid" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:.75rem;">
            <div class="cu04-card" style="padding:.75rem;">
                <span class="f15-muted">{{ __('loyalty.fields.current_balance') }}</span>
                <strong style="display:block; font-size:1.35rem; color:var(--gold, #c59b43);">{{ number_format($loyaltyAccount->balance_points) }}</strong>
            </div>
            <div class="cu04-card" style="padding:.75rem;">
                <span class="f15-muted">{{ __('loyalty.fields.total_earned') }}</span>
                <strong style="display:block; font-size:1.15rem;">{{ number_format($loyaltyAccount->total_earned_points) }}</strong>
            </div>
            <div class="cu04-card" style="padding:.75rem;">
                <span class="f15-muted">{{ __('loyalty.fields.total_reversed') }}</span>
                <strong style="display:block; font-size:1.15rem;">{{ number_format($loyaltyAccount->total_reversed_points) }}</strong>
            </div>
            @if ($loyaltyAccount->pending_settlement_points > 0)
                <div class="cu04-card" style="padding:.75rem;">
                    <span class="f15-muted">{{ __('loyalty.fields.pending_settlement') }}</span>
                    <strong style="display:block; font-size:1.15rem; color:#dc2626;">{{ number_format($loyaltyAccount->pending_settlement_points) }}</strong>
                </div>
            @endif
        </div>
    </section>
@endif
