@props(['title', 'active' => 'login'])
<x-layout :title="$title">
    <section class="f15-shell">
        <aside class="f15-sidebar" aria-label="{{ __('f15.nav.account') }}">
            <h2 class="f15-sidebar-title">{{ __('f15.nav.account') }}</h2>
            <nav class="f15-nav">
                <a href="{{ route('login') }}" @class(['is-active' => $active === 'login']) @if($active === 'login') aria-current="page" @endif>{{ __('f15.nav.login') }}</a>
                <a href="{{ route('register') }}" @class(['is-active' => $active === 'register']) @if($active === 'register') aria-current="page" @endif>{{ __('f15.nav.register') }}</a>
                <a href="{{ route('password.forgot') }}" @class(['is-active' => $active === 'forgot']) @if($active === 'forgot') aria-current="page" @endif>{{ __('f15.nav.forgot') }}</a>
            </nav>
        </aside>
        <div class="f15-main">
            {{ $slot }}
        </div>
    </section>
</x-layout>
