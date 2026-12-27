<x-layout :title="__('phone.track_title')">
    <section class="order-track" @if($order) data-track-poll="{{ route('orders.track.poll') }}" data-track-terminal="{{ in_array($order->status, ['delivered', 'canceled', 'returned'], true) ? '1' : '0' }}" @endif>
        <h1>{{ __('phone.track_title') }}</h1>
        @if ($order)
            <p>{{ __('order.order_number') }}: <bdi dir="ltr">{{ $order->public_reference }}</bdi> <button type="button" data-copy-phone="{{ $order->public_reference }}">{{ __('phone.copy') }}</button></p>
            <p>{{ __('order.status') }}: <span data-track-status>{{ __('order.statuses.'.$order->status) }}</span></p>
            <p>{{ __('ui.common.payment_status') }}: <span data-track-payment>{{ __('tracking.payments.'.$order->payment_status) }}</span></p>
            @if ($order->payment_method)
                <p>{{ __('phone.payment_method') }}: {{ __('phone.payment_methods.'.$order->payment_method) }}</p>
            @endif
            <ol data-track-history>
                @foreach ($order->histories->sortBy('created_at') as $history)
                    <li><time datetime="{{ $history->created_at?->toIso8601String() }}">{{ $history->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</time> — {{ $history->status_label ?: __('order.statuses.'.$history->status) }}</li>
                @endforeach
            </ol>
            <p data-track-stale role="status" hidden>{{ __('tracking.stale') }}</p>
            <div class="order-track__actions">
            <button type="button" data-track-retry>{{ __('tracking.refresh') }}</button>
            <a href="{{ route('orders.track.print') }}">{{ __('tracking.print') }}</a>
            </div>
            @if (app(\App\Support\StorefrontLinks::class)->get('whatsapp'))
                <section class="c01-contact-card">
                    <h2>{{ __('c01.request_return') }}</h2>
                    @if ($order->delivered_at)
                        <p>{{ __('c01.ordinary_guidance') }}</p>
                        <p>{{ __('c01.defect_guidance') }}</p>
                        @if (now()->greaterThan($order->delivered_at->copy()->addHours(6)))<p>{{ __('c01.contact_review') }}</p>@endif
                    @else
                        <p>{{ in_array($order->status, ['delivered', 'returned'], true) ? __('c01.delivery_unknown') : __('c01.before_delivery') }}</p>
                    @endif
                    <a href="https://wa.me/{{ ltrim(app(\App\Support\StorefrontLinks::class)->get('whatsapp'), '+') }}?text={{ rawurlencode(__('c01.return_message', ['reference' => $order->public_reference])) }}" target="_blank" rel="noopener noreferrer">{{ __('c01.request_return') }}</a>
                    <a href="https://wa.me/{{ ltrim(app(\App\Support\StorefrontLinks::class)->get('whatsapp'), '+') }}?text={{ rawurlencode(__('c01.problem_message', ['reference' => $order->public_reference])) }}" target="_blank" rel="noopener noreferrer">{{ __('c01.report_problem') }}</a>
                    <p>{{ __('c01.send_whatsapp') }} <a href="{{ route('info.returns') }}">{{ __('info.returns.title') }}</a></p>
                </section>
                <a href="https://wa.me/{{ ltrim(app(\App\Support\StorefrontLinks::class)->get('whatsapp'), '+') }}?text={{ rawurlencode(__('tracking.inquiry', ['reference' => $order->public_reference])) }}" target="_blank" rel="noopener noreferrer">{{ __('f11.ask_whatsapp') }}</a>
                <p>{{ __('tracking.cancel_guidance') }}</p>
            @endif
        @else
            <p>{{ __('phone.track_help') }}</p>
            @error('reference')<p role="alert">{{ $message }}</p>@enderror
            <form method="post" action="{{ route('orders.track.lookup') }}">
                @csrf
                <label>{{ __('phone.reference') }} <input name="reference" value="{{ old('reference') }}" required maxlength="40" dir="ltr"></label>
                <x-phone-field />
                <button type="submit">{{ __('phone.track_action') }}</button>
            </form>
        @endif
    </section>
</x-layout>
