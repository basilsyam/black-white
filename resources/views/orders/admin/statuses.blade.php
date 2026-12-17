<x-admin-layout>
    <h2>{{ __('order.workflow.order_statuses') }}</h2>

    <form method="post" action="{{ route('admin.order-statuses.store') }}">
        @csrf
        <input name="code" placeholder="code (optional)">
        <select name="fulfillment_semantics">
            <option value="follow_up">follow_up</option>
            <option value="confirmed">confirmed</option>
        </select>
        <input name="name_ar" placeholder="{{ __('order.name_ar') }}" required>
        <input name="name_en" placeholder="{{ __('order.name_en') }}" required>
        <input name="name_he" placeholder="{{ __('order.name_he') }}" required>
        <input type="number" name="sort_order" value="100">
        <button type="submit">{{ __('order.save') }}</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Semantics</th>
                <th>Core</th>
                <th>AR</th>
                <th>EN</th>
                <th>HE</th>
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
                                <button type="submit">Archive</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-admin-layout>
