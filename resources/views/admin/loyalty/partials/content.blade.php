<div data-loyalty-content>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:.75rem; margin-bottom:1rem;">
        <div class="cu04-card" style="padding:.85rem; border-color:var(--gold, #c59b43);">
            <span class="f15-muted">{{ __('loyalty.kpi.total_balance') }}</span>
            <strong style="display:block; font-size:1.5rem; color:var(--gold, #c59b43);" data-loyalty-kpi-balance>{{ number_format($summary['total_balance']) }}</strong>
        </div>
        <div class="cu04-card" style="padding:.85rem;">
            <span class="f15-muted">{{ __('loyalty.kpi.accounts_count') }}</span>
            <strong style="display:block; font-size:1.35rem;">{{ number_format($summary['accounts_count']) }}</strong>
        </div>
        <div class="cu04-card" style="padding:.85rem;">
            <span class="f15-muted">{{ __('loyalty.kpi.total_earned') }}</span>
            <strong style="display:block; font-size:1.35rem;">{{ number_format($summary['total_earned']) }}</strong>
        </div>
        <div class="cu04-card" style="padding:.85rem;">
            <span class="f15-muted">{{ __('loyalty.kpi.total_reversed') }}</span>
            <strong style="display:block; font-size:1.35rem;">{{ number_format($summary['total_reversed']) }}</strong>
        </div>
        <div class="cu04-card" style="padding:.85rem;">
            <span class="f15-muted">{{ __('loyalty.kpi.pending_settlement') }}</span>
            <strong style="display:block; font-size:1.35rem;">{{ number_format($summary['pending_settlement']) }}</strong>
        </div>
    </div>

    <div class="cu04-tabs" role="tablist" style="display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1rem;">
        @if ($canRetail || $canWholesale)
            <a href="{{ route('admin.loyalty.index', array_merge(request()->query(), ['tab' => 'balances'])) }}"
               data-loyalty-tab="balances"
               @class(['cu04-btn-primary' => $tab === 'balances', 'cu04-btn-ghost' => $tab !== 'balances'])>
                {{ __('loyalty.tabs.balances') }}
            </a>
        @endif
        @if ($canLedger)
            <a href="{{ route('admin.loyalty.index', array_merge(request()->query(), ['tab' => 'ledger'])) }}"
               data-loyalty-tab="ledger"
               @class(['cu04-btn-primary' => $tab === 'ledger', 'cu04-btn-ghost' => $tab !== 'ledger'])>
                {{ __('loyalty.tabs.ledger') }}
            </a>
        @endif
        @if ($canReports)
            <a href="{{ route('admin.loyalty.index', array_merge(request()->query(), ['tab' => 'reports'])) }}"
               data-loyalty-tab="reports"
               @class(['cu04-btn-primary' => $tab === 'reports', 'cu04-btn-ghost' => $tab !== 'reports'])>
                {{ __('loyalty.tabs.reports') }}
            </a>
        @endif
        @if ($canSettings)
            <a href="{{ route('admin.loyalty.index', array_merge(request()->query(), ['tab' => 'settings'])) }}"
               data-loyalty-tab="settings"
               @class(['cu04-btn-primary' => $tab === 'settings', 'cu04-btn-ghost' => $tab !== 'settings'])>
                {{ __('loyalty.tabs.settings') }}
            </a>
        @endif
    </div>

    @if (in_array($tab, ['balances', 'ledger'], true))
        <form method="get" action="{{ route('admin.loyalty.index') }}" data-loyalty-filter-form data-no-pending class="cu04-card" style="padding:.85rem; margin-bottom:1rem;">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:.65rem; align-items:end;">
                <label>
                    <span>{{ __('loyalty.common.search') }}</span>
                    <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('loyalty.placeholders.search') }}" data-loyalty-search>
                </label>
                <label>
                    <span>{{ __('loyalty.fields.audience') }}</span>
                    <select name="audience">
                        <option value="all" @selected($audienceFilter === 'all')>{{ __('ui.common.all') }}</option>
                        @if ($canRetail)
                            <option value="retail" @selected($audienceFilter === 'retail')>{{ __('loyalty.audiences.retail') }}</option>
                        @endif
                        @if ($canWholesale)
                            <option value="wholesale" @selected($audienceFilter === 'wholesale')>{{ __('loyalty.audiences.wholesale') }}</option>
                        @endif
                    </select>
                </label>
                @if ($tab === 'ledger')
                    <label>
                        <span>{{ __('loyalty.fields.movement_type') }}</span>
                        <select name="movement_type">
                            <option value="all" @selected($movementType === 'all')>{{ __('ui.common.all') }}</option>
                            @foreach (['earn', 'manual_add', 'manual_deduct', 'refund_reversal', 'cancellation_reversal', 'order_edit_add', 'order_edit_reversal'] as $mt)
                                <option value="{{ $mt }}" @selected($movementType === $mt)>{{ __('loyalty.movement_types.'.$mt) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span>{{ __('loyalty.fields.date_from') }}</span>
                        <input type="date" name="date_from" value="{{ $dateFrom }}">
                    </label>
                    <label>
                        <span>{{ __('loyalty.fields.date_to') }}</span>
                        <input type="date" name="date_to" value="{{ $dateTo }}">
                    </label>
                @endif
                <div style="display:flex; gap:.5rem;">
                    <button type="submit" class="cu04-btn-primary">{{ __('ui.common.filter') }}</button>
                    <a href="{{ route('admin.loyalty.index', ['tab' => $tab]) }}" data-loyalty-reset class="cu04-btn-ghost">{{ __('ui.common.reset') }}</a>
                </div>
            </div>
        </form>
    @endif

    @if ($tab === 'balances')
        <div class="cu04-card">
            <x-data-table>
                <x-slot:head>
                    <tr>
                        <th>{{ __('loyalty.fields.account_name') }}</th>
                        <th>{{ __('loyalty.fields.audience') }}</th>
                        <th>{{ __('loyalty.fields.current_balance') }}</th>
                        <th>{{ __('loyalty.fields.total_earned') }}</th>
                        <th>{{ __('loyalty.fields.total_reversed') }}</th>
                        <th>{{ __('loyalty.fields.pending_settlement') }}</th>
                        <th>{{ __('loyalty.common.actions') }}</th>
                    </tr>
                </x-slot:head>
                @forelse ($accounts as $acc)
                    <tr data-loyalty-row="{{ $acc->user_id }}">
                        <td>
                            <strong>{{ $acc->user?->name ?? '—' }}</strong>
                            <div class="f15-muted"><bdi dir="ltr">{{ $acc->user?->username ?? '' }}</bdi> · <bdi dir="ltr">{{ $acc->user?->phone ?? '' }}</bdi></div>
                        </td>
                        <td>
                            <x-status-badge :status="$acc->audience === 'wholesale' ? 'approved' : 'active'" :label="__('loyalty.audiences.'.$acc->audience)" />
                        </td>
                        <td class="bw-col-nowrap"><strong style="color:var(--gold, #c59b43);" data-cell="balance">{{ number_format($acc->balance_points) }}</strong></td>
                        <td class="bw-col-nowrap" data-cell="earned">{{ number_format($acc->total_earned_points) }}</td>
                        <td class="bw-col-nowrap" data-cell="reversed">{{ number_format($acc->total_reversed_points) }}</td>
                        <td class="bw-col-nowrap" data-cell="settlement">{{ number_format($acc->pending_settlement_points) }}</td>
                        <td class="bw-col-nowrap">
                            @if (auth()->user()?->can('loyalty.add_points') || auth()->user()?->can('loyalty.deduct_points'))
                                <button type="button"
                                        class="cu04-btn-ghost"
                                        data-loyalty-adjust-open
                                        data-user-id="{{ $acc->user_id }}"
                                        data-user-name="{{ $acc->user?->name }}"
                                        data-balance="{{ $acc->balance_points }}"
                                        data-adjust-url="{{ route('admin.loyalty.adjust', $acc->user_id) }}">
                                    {{ __('loyalty.actions.adjust') }}
                                </button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="f15-muted">{{ __('loyalty.balances.empty') }}</td>
                    </tr>
                @endforelse
            </x-data-table>
            <div style="margin-top:1rem;" data-loyalty-pagination>
                {{ $accounts->links() }}
            </div>
        </div>
    @elseif ($tab === 'ledger' && $canLedger)
        <div class="cu04-card">
            <x-data-table>
                <x-slot:head>
                    <tr>
                        <th>{{ __('loyalty.fields.date') }}</th>
                        <th>{{ __('loyalty.fields.account_name') }}</th>
                        <th>{{ __('loyalty.fields.movement_type') }}</th>
                        <th>{{ __('loyalty.fields.points') }}</th>
                        <th>{{ __('loyalty.fields.balance_after') }}</th>
                        <th>{{ __('loyalty.fields.reference') }}</th>
                        <th>{{ __('loyalty.fields.reason') }}</th>
                        <th>{{ __('loyalty.fields.actor') }}</th>
                    </tr>
                </x-slot:head>
                @forelse ($movements as $m)
                    <tr>
                        <td class="bw-col-nowrap">{{ $m->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</td>
                        <td>{{ $m->user?->name ?? '—' }}</td>
                        <td>{{ __('loyalty.movement_types.'.$m->movement_type) }}</td>
                        <td class="bw-col-nowrap">
                            <bdi dir="ltr" style="font-weight:700; color:{{ $m->points_delta >= 0 ? '#16a34a' : '#dc2626' }};">
                                {{ $m->points_delta >= 0 ? '+'.number_format($m->points_delta) : number_format($m->points_delta) }}
                            </bdi>
                        </td>
                        <td class="bw-col-nowrap">{{ number_format($m->balance_after) }}</td>
                        <td class="bw-col-nowrap"><bdi dir="ltr">{{ $m->order?->order_number ?? $m->reference ?? '—' }}</bdi></td>
                        <td>{{ $m->reason ?? '—' }}</td>
                        <td>{{ $m->actor?->name ?? __('loyalty.actor_system') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="f15-muted">{{ __('loyalty.ledger.empty') }}</td>
                    </tr>
                @endforelse
            </x-data-table>
            <div style="margin-top:1rem;" data-loyalty-pagination>
                {{ $movements->links() }}
            </div>
        </div>
    @elseif ($tab === 'reports' && $canReports)
        <div class="cu04-card">
            <header style="display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1rem;">
                <div>
                    <h3 style="margin:0;">{{ __('loyalty.reports.title') }}</h3>
                    <p class="f15-muted" style="margin:.25rem 0 0;">{{ __('loyalty.reports.subtitle') }}</p>
                </div>
                @can('loyalty.export_reports')
                    <a href="{{ route('admin.loyalty.export') }}" class="cu04-btn-primary">
                        {{ __('loyalty.actions.export_excel') }}
                    </a>
                @endcan
            </header>
            <p class="f15-hint">{{ __('loyalty.reports.summary_note', ['balance' => number_format($summary['total_balance']), 'earned' => number_format($summary['total_earned']), 'reversed' => number_format($summary['total_reversed'])]) }}</p>
        </div>
    @elseif ($tab === 'settings' && $canSettings)
        <div class="cu04-card">
            <h3 style="margin-top:0;">{{ __('loyalty.settings.title') }}</h3>
            <form method="post" action="{{ route('admin.loyalty.settings.update') }}" data-loyalty-settings-form data-no-pending>
                @csrf
                @method('PATCH')
                <div style="display:grid; gap:.85rem; max-width:540px;">
                    @can('loyalty.manage_settings')
                        <label style="display:flex; align-items:center; gap:.65rem;">
                            <input type="checkbox" name="enabled" value="1" @checked($setting->enabled)>
                            <span>
                                <strong>{{ __('loyalty.settings.enabled_label') }}</strong>
                                <small class="f15-muted" style="display:block;">{{ __('loyalty.settings.enabled_hint') }}</small>
                            </span>
                        </label>
                        @if ($setting->activated_at)
                            <p class="f15-muted" style="margin:0;">
                                {{ __('loyalty.settings.activated_at', ['date' => $setting->activated_at->timezone('Asia/Hebron')->format('Y-m-d H:i')]) }}
                            </p>
                        @endif
                    @endcan

                    @can('loyalty.manage_visibility')
                        <label style="display:flex; align-items:center; gap:.65rem;">
                            <input type="checkbox" name="show_retail" value="1" @checked($setting->show_retail)>
                            <span>
                                <strong>{{ __('loyalty.settings.show_retail_label') }}</strong>
                                <small class="f15-muted" style="display:block;">{{ __('loyalty.settings.visibility_hint') }}</small>
                            </span>
                        </label>
                        <label style="display:flex; align-items:center; gap:.65rem;">
                            <input type="checkbox" name="show_wholesale" value="1" @checked($setting->show_wholesale)>
                            <span>
                                <strong>{{ __('loyalty.settings.show_wholesale_label') }}</strong>
                                <small class="f15-muted" style="display:block;">{{ __('loyalty.settings.visibility_hint') }}</small>
                            </span>
                        </label>
                    @endcan

                    <div>
                        <button type="submit" class="cu04-btn-primary">{{ __('loyalty.common.save') }}</button>
                    </div>
                </div>
            </form>

            @if ($periodLogs->isNotEmpty())
                <h4 style="margin:1.5rem 0 .75rem;">{{ __('loyalty.settings.period_logs_title') }}</h4>
                <x-data-table>
                    <x-slot:head>
                        <tr>
                            <th>{{ __('loyalty.fields.date') }}</th>
                            <th>{{ __('loyalty.fields.action') }}</th>
                            <th>{{ __('loyalty.settings.enabled_label') }}</th>
                            <th>{{ __('loyalty.settings.show_retail_label') }}</th>
                            <th>{{ __('loyalty.settings.show_wholesale_label') }}</th>
                            <th>{{ __('loyalty.fields.actor') }}</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($periodLogs as $log)
                        <tr>
                            <td class="bw-col-nowrap">{{ $log->created_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') }}</td>
                            <td>{{ __('loyalty.period_actions.'.$log->action) }}</td>
                            <td>{{ $log->enabled ? __('loyalty.common.yes') : __('loyalty.common.no') }}</td>
                            <td>{{ $log->show_retail ? __('loyalty.common.yes') : __('loyalty.common.no') }}</td>
                            <td>{{ $log->show_wholesale ? __('loyalty.common.yes') : __('loyalty.common.no') }}</td>
                            <td>{{ $log->actor?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </x-data-table>
            @endif
        </div>
    @endif
</div>
