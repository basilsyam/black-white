<x-f16-account-shell :title="__('f16.overview.title')" active-tab="overview" :partial="$partial ?? false">
    <div class="f16-hero">
        @if ($user->isApprovedMerchant())
            <span class="f16-status-pill is-active">{{ __('f18.approved_badge') }}</span>
        @endif
        <h1>{{ __('f16.overview.welcome', ['name' => $user->name]) }}</h1>
        <p class="f16-hero-sub">{{ __('f16.overview.subtitle') }}</p>
    </div>

    @if ($user->isApprovedMerchant())
        <section class="f16-box">
            <header class="f16-box-header">
                <h2>{{ __('f18.business_summary') }}</h2>
                <a href="{{ route('merchant.apply') }}" class="f15-link-gold">{{ __('f16.overview.edit_profile') }}</a>
            </header>
            <dl class="f16-dl">
                @if (! empty($merchantApp))
                    <div><dt>{{ __('f17.fields.business_name') }}</dt><dd>{{ $merchantApp->business_name }}</dd></div>
                    <div><dt>{{ __('f17.fields.city') }}</dt><dd>{{ $merchantApp->country }} — {{ $merchantApp->city }}</dd></div>
                @endif
                <div>
                    <dt>{{ __('f18.wholesale_submitted_total') }}</dt>
                    <dd><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($stats['wholesale_total_agorot'] ?? 0) }} {{ __('ui.currency') }}</bdi></dd>
                </div>
            </dl>
        </section>
    @elseif ($user->account_type === 'customer')
        @php
            $mStatus = $user->merchant_status;
            $mPillClass = match ($mStatus) {
                'pending' => 'is-pending',
                'rejected' => 'is-rejected',
                'suspended' => 'is-suspended',
                default => '',
            };
            $mHint = match ($mStatus) {
                'pending' => __('f17.pending_card.body'),
                'rejected' => __('f17.rejected_card.generic_reason'),
                'suspended' => __('f17.suspended_card.body'),
                default => __('f17.subtitle'),
            };
            $mCta = match ($mStatus) {
                'rejected' => __('f17.reapply'),
                'pending', 'suspended' => __('f17.nav_label'),
                default => __('f17.entry_cta'),
            };
        @endphp
        <section class="f16-box f16-merchant-banner">
            <div class="f16-merchant-banner-body">
                @if ($mStatus)
                    <span class="f16-status-pill {{ $mPillClass }}">{{ __('f17.statuses.'.$mStatus) }}</span>
                @else
                    <strong>{{ __('f17.entry_cta') }}</strong>
                @endif
                <p class="f15-hint">{{ $mHint }}</p>
            </div>
            <a href="{{ route('merchant.apply') }}" class="f15-btn-secondary">{{ $mCta }}</a>
        </section>
    @endif

    <div class="f16-stats" aria-label="{{ __('f16.overview.summary') }}">
        <a href="{{ route('account.orders') }}" data-f16-tab="orders" class="f16-stat-card">
            <span class="f16-stat-label">{{ __('f16.overview.orders_label') }}</span>
            <strong class="f16-stat-value">{{ $stats['orders'] }}</strong>
            <span class="f16-stat-sub">{{ __('f16.overview.current_orders', ['count' => $stats['current_orders']]) }}</span>
        </a>
        <a href="{{ route('account.profile') }}" data-f16-tab="profile" class="f16-stat-card">
            <span class="f16-stat-label">{{ __('f16.overview.addresses_label') }}</span>
            <strong class="f16-stat-value">{{ $stats['addresses'] }}</strong>
        </a>
        <a href="{{ route('account.favorites') }}" data-f16-tab="favorites" class="f16-stat-card">
            <span class="f16-stat-label">{{ __('f16.overview.favorites_label') }}</span>
            <strong class="f16-stat-value">{{ $stats['favorites'] }}</strong>
        </a>
        @if (($loyaltyVisible ?? false) && $loyaltyAccount)
            <a href="{{ route('account.points') }}" data-f16-tab="points" class="f16-stat-card is-highlight">
                <span class="f16-stat-label">{{ __('loyalty.my_points') }}</span>
                <strong class="f16-stat-value">{{ number_format($loyaltyAccount->balance_points) }}</strong>
            </a>
        @endif
    </div>

    <div class="f16-overview-grid">
        <section class="f16-box">
            <header class="f16-box-header">
                <h2>{{ __('f16.overview.recent_orders') }}</h2>
                <a href="{{ route('account.orders') }}" data-f16-tab="orders" class="f15-link-gold">{{ __('f16.overview.view_all_orders') }}</a>
            </header>

            @if ($recentOrders->isEmpty())
                <div class="f16-empty">
                    <p>{{ __('f16.overview.no_orders_yet') }}</p>
                    <a class="f15-btn-primary" href="{{ route('catalog.index') }}">{{ __('f16.overview.shop_now') }}</a>
                </div>
            @else
                <ul class="f16-recent-list">
                    @foreach ($recentOrders as $order)
                        <li class="f16-recent-item">
                            <div>
                                <a class="f16-order-ref" href="{{ route('account.orders.show', $order) }}"><bdi dir="ltr">{{ $order->public_reference }}</bdi></a>
                                <span class="f16-meta">{{ $order->submitted_at?->timezone('Asia/Hebron')->format('Y-m-d') }}</span>
                            </div>
                            <div class="f16-recent-end">
                                <span class="f16-badge f16-badge-{{ $order->status }}">{{ \App\Models\OrderStatus::labelFor($order->status) }}</span>
                                <strong class="f16-amount"><bdi dir="ltr">{{ \App\Support\Money::fromAgorot($order->final_total_agorot) }} {{ __('ui.currency') }}</bdi></strong>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="f16-box">
            <header class="f16-box-header">
                <h2>{{ __('f16.overview.quick_profile') }}</h2>
                <a href="{{ route('account.profile') }}" data-f16-tab="profile" class="f15-link-gold">{{ __('f16.overview.edit_profile') }}</a>
            </header>
            <dl class="f16-dl">
                <div><dt>{{ __('f15.register.full_name') }}</dt><dd>{{ $user->name }}</dd></div>
                <div><dt>{{ __('f15.register.phone') }}</dt><dd><bdi dir="ltr">{{ $user->phone_canonical ?? $user->phone ?? '—' }}</bdi></dd></div>
                <div><dt>{{ __('f15.register.email') }}</dt><dd><bdi dir="ltr">{{ $user->email ?? '—' }}</bdi></dd></div>
            </dl>
        </section>
    </div>
</x-f16-account-shell>
