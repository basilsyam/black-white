<x-admin-layout>
    <h2>{{ __('order.workflow.order_statuses') }}</h2>

    <form method="post" action="{{ route('admin.order-statuses.store') }}">
        @csrf
        <select name="fulfillment_semantics" aria-label="{{ __('ui.common.semantics') }}">
            <option value="follow_up">{{ __('ui.common.follow_up') }}</option>
            <option value="confirmed">{{ __('ui.common.confirmed') }}</option>
        </select>
        <input name="name_en" placeholder="{{ __('order.name_en') }}" required>
        <input name="name_ar" placeholder="{{ __('order.name_ar') }}" required>
        <input name="name_he" placeholder="{{ __('order.name_he') }}" required>
        <input type="number" name="sort_order" value="100" aria-label="{{ __('catalog.sort_order') }}">
        <button type="submit">{{ __('order.save') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>{{ __('ui.common.code') }}</th>
                <th>{{ __('ui.common.semantics') }}</th>
                <th>{{ __('ui.common.core') }}</th>
                <th>{{ __('ui.common.arabic') }}</th>
                <th>{{ __('ui.common.english') }}</th>
                <th>{{ __('ui.common.hebrew') }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($statuses as $st)
                <tr>
                    <td>{{ $st->code }}</td>
                    <td>{{ $st->fulfillment_semantics }}</td>
                    <td>{{ $st->is_core ? '✓' : '—' }}</td>
                    <td>{{ $st->name_ar }}</td>
                    <td>{{ $st->name_en }}</td>
                    <td>{{ $st->name_he }}</td>
                    <td>
                        @if (! $st->is_core && ! $st->trashed())
                            <form method="post" action="{{ route('admin.order-statuses.archive', $st) }}">
                                @csrf
                                <button type="submit">{{ __('ui.common.archive') }}</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-admin-layout>
