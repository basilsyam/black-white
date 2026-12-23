@if ($customers->isEmpty())
    <p class="f16-staff-empty">{{ __('f16.staff.empty') }}</p>
@else
    <div class="f16-staff-table-wrap">
        <table class="f16-staff-table">
            <thead>
                <tr>
                    <th>{{ __('f16.staff.col_name') }}</th>
                    <th>{{ __('f16.staff.col_phone') }}</th>
                    <th>{{ __('f16.staff.col_email') }}</th>
                    <th>{{ __('f16.staff.col_status') }}</th>
                    <th>{{ __('f16.staff.col_orders') }}</th>
                    <th>{{ __('f16.staff.col_created') }}</th>
                    <th>{{ __('f16.staff.col_actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($customers as $customer)
                    <tr>
                        <td data-label="{{ __('f16.staff.col_name') }}"><strong>{{ $customer->name }}</strong></td>
                        <td data-label="{{ __('f16.staff.col_phone') }}"><bdi dir="ltr">{{ $customer->phone_canonical ?? $customer->phone ?? '—' }}</bdi></td>
                        <td data-label="{{ __('f16.staff.col_email') }}"><bdi dir="ltr">{{ $customer->email ?? '—' }}</bdi></td>
                        <td data-label="{{ __('f16.staff.col_status') }}">
                            <span class="f16-status-pill {{ $customer->active ? 'is-active' : 'is-suspended' }}">
                                {{ $customer->active ? __('f16.staff.status_active') : __('f16.staff.status_suspended') }}
                            </span>
                        </td>
                        <td data-label="{{ __('f16.staff.col_orders') }}">{{ $customer->customer_orders_count }}</td>
                        <td data-label="{{ __('f16.staff.col_created') }}"><bdi dir="ltr">{{ $customer->created_at?->timezone('Asia/Hebron')->format('Y-m-d') }}</bdi></td>
                        <td data-label="{{ __('f16.staff.col_actions') }}">
                            <a href="{{ route('admin.customers.show', $customer) }}"
                                data-f16-staff-open="{{ route('admin.customers.show', $customer) }}"
                                class="f16-staff-btn-secondary">
                                {{ __('f16.staff.view_detail') }}
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="f16-pagination" data-f16-staff-pagination>
        {{ $customers->links() }}
    </div>
@endif
