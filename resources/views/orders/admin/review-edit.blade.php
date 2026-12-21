<x-admin-layout>
    <p>{{ __('corrections.review_edit') }}</p>
    <dl>
        <dt>{{ __('corrections.previous_total') }}</dt>
        <dd><bdi>{{ \App\Support\Money::fromAgorot($before['final_total_agorot']) }} ILS</bdi></dd>
        <dt>{{ __('corrections.new_total') }}</dt>
        <dd><bdi>{{ \App\Support\Money::fromAgorot($after['final_total_agorot']) }} ILS</bdi></dd>
    </dl>
    <form method="post" action="{{ $formAction }}">
        @csrf
        @method('PATCH')
        <input name="confirmation_token" type="hidden" value="{{ $confirmation_token }}">
        @foreach (\Illuminate\Support\Arr::dot($formData) as $key => $value)
            @if (is_scalar($value) || $value === null)
                @php($segments = explode('.', $key))
                <input type="hidden" name="{{ array_shift($segments).($segments ? '['.implode('][', $segments).']' : '') }}" value="{{ $value }}">
            @endif
        @endforeach
        <button type="submit">{{ __('corrections.approve_edit') }}</button>
        <a href="{{ route('admin.orders.show', $order) }}">{{ __('corrections.return_to_order') }}</a>
    </form>
</x-admin-layout>
