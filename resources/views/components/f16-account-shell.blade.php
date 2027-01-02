@props(['title', 'activeTab' => 'overview', 'partial' => false])
@if ($partial)
    <div data-f16-panel data-active-tab="{{ $activeTab }}">
        {{ $slot }}
    </div>
@else
<x-layout :title="$title">
    <section class="f16-shell" data-f16-shell
        data-csrf="{{ csrf_token() }}"
        data-sync-url="{{ route('account.sync_guest_state') }}"
        @if(session('bw_sync_guest_state')) data-should-sync="1" @endif>
        <aside class="f16-sidebar" aria-label="{{ __('f16.nav.overview') }}">
            <details class="f16-mobile-nav" open>
                <summary class="f16-mobile-nav-summary">{{ __('f16.nav.menu_toggle') }}</summary>
                <nav class="f16-nav" data-f16-nav>
                    <a href="{{ route('account.overview') }}" data-f16-tab="overview" @class(['is-active' => $activeTab === 'overview']) @if($activeTab === 'overview') aria-current="page" @endif>{{ __('f16.nav.overview') }}</a>
                    <a href="{{ route('account.orders') }}" data-f16-tab="orders" @class(['is-active' => $activeTab === 'orders']) @if($activeTab === 'orders') aria-current="page" @endif>{{ __('f16.nav.orders') }}</a>
                    <a href="{{ route('account.profile') }}" data-f16-tab="profile" @class(['is-active' => $activeTab === 'profile']) @if($activeTab === 'profile') aria-current="page" @endif>{{ __('f16.nav.profile') }}</a>
                    <a href="{{ route('account.favorites') }}" data-f16-tab="favorites" @class(['is-active' => $activeTab === 'favorites']) @if($activeTab === 'favorites') aria-current="page" @endif>{{ __('f16.nav.favorites') }}</a>
                    @if (app(\App\Services\LoyaltyPointsService::class)->isVisibleForUser(auth()->user()))
                        <a href="{{ route('account.points') }}" data-f16-tab="points" @class(['is-active' => $activeTab === 'points']) @if($activeTab === 'points') aria-current="page" @endif>{{ __('loyalty.my_points') }}</a>
                    @endif
                    <a href="{{ route('merchant.apply') }}" @class(['is-active' => $activeTab === 'merchant']) @if($activeTab === 'merchant') aria-current="page" @endif>{{ auth()->user()?->merchant_status ? __('f17.nav_label') : __('f17.entry_cta') }}</a>
                    <a href="{{ route('account.password') }}" data-f16-tab="password" @class(['is-active' => $activeTab === 'password']) @if($activeTab === 'password') aria-current="page" @endif>{{ __('f16.nav.password') }}</a>
                    <form method="post" action="{{ route('logout') }}" class="f16-logout-form">
                        @csrf
                        <button type="submit" class="f16-logout-btn">{{ __('f16.nav.logout') }}</button>
                    </form>
                </nav>
            </details>
        </aside>

        <div class="f16-main">
            <div class="f16-toast" data-f16-toast role="status" aria-live="polite" hidden></div>
            <div data-f16-content>
                <div data-f16-panel data-active-tab="{{ $activeTab }}">
                    {{ $slot }}
                </div>
            </div>
        </div>

        <dialog class="f16-confirm-dialog" data-f16-confirm-dialog>
            <p data-f16-confirm-message></p>
            <div class="f16-dialog-actions">
                <button type="button" class="f15-btn-primary" data-f16-confirm-yes>{{ __('ui.common.confirm') }}</button>
                <button type="button" class="f15-btn-secondary" data-f16-confirm-no>{{ __('f16.addresses.cancel') }}</button>
            </div>
        </dialog>
    </section>
</x-layout>
@endif
