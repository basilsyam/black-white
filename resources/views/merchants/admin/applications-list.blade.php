@if ($applications->isEmpty())
    <p class="f16-staff-empty">{{ __('f17.admin.empty') }}</p>
@else
    <div class="f16-staff-table-wrap">
        <table class="f16-staff-table">
            <thead>
                <tr>
                    <th>{{ __('f17.pending_card.reference') }}</th>
                    <th>{{ __('f17.fields.business_name') }}</th>
                    <th>{{ __('f17.fields.responsible_name') }}</th>
                    <th>{{ __('f17.fields.country') }} / {{ __('f17.fields.city') }}</th>
                    <th>{{ __('f16.staff.col_status') }}</th>
                    <th>{{ __('f17.pending_card.date') }}</th>
                    <th>{{ __('f16.staff.col_actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($applications as $app)
                    <tr>
                        <td><bdi dir="ltr">{{ $app->reference }}</bdi></td>
                        <td><strong>{{ $app->business_name }}</strong></td>
                        <td>{{ $app->responsible_name }}</td>
                        <td>{{ $app->country }} / {{ $app->city }}</td>
                        <td>
                            <span class="f16-status-pill {{ match($app->status) { 'approved' => 'is-active', 'pending' => 'is-pending', 'rejected' => 'is-rejected', default => 'is-suspended' } }}">
                                {{ __('f17.statuses.'.$app->status) }}
                            </span>
                        </td>
                        <td><bdi dir="ltr">{{ $app->created_at?->timezone('Asia/Hebron')->format('Y-m-d') }}</bdi></td>
                        <td>
                            <a href="{{ route('admin.merchant-applications.show', $app) }}"
                                data-f16-staff-open="{{ route('admin.merchant-applications.show', $app) }}"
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
        {{ $applications->links() }}
    </div>
@endif
