<div data-offer-show-content>
    <header style="display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1rem;">
        <div style="display:flex; align-items:center; gap:.65rem; flex-wrap:wrap;">
            <h1 style="margin:0;">{{ $offer->localized('name') }}</h1>
            <x-status-badge :status="$offer->displayStatus()" :label="__('f07.'.$offer->displayStatus())" />
        </div>
        <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
            <a href="{{ route('admin.offers.index') }}" class="cu04-btn-ghost">{{ __('f07.back_to_list') }}</a>
            <a href="{{ route('admin.offers.edit', $offer) }}" class="cu04-btn-primary">{{ __('catalog.edit') }}</a>
            @if ($offer->status === 'active')
                <form method="post" action="{{ route('admin.offers.stop', $offer) }}" data-offer-command data-no-pending data-confirm="{{ __('f07.confirm_stop') }}" style="display:inline;">
                    @csrf
                    <input type="hidden" name="version" value="{{ $offer->version }}">
                    <button type="submit" class="cu04-btn-ghost" style="color:#dc2626; border-color:#dc2626;">{{ __('pricing.stop') }}</button>
                </form>
            @elseif ($offer->status === 'stopped')
                <form method="post" action="{{ route('admin.offers.resume', $offer) }}" data-offer-command data-no-pending style="display:inline;">
                    @csrf
                    <input type="hidden" name="version" value="{{ $offer->version }}">
                    <button type="submit" class="cu04-btn-ghost">{{ __('f07.resume') }}</button>
                </form>
            @endif
        </div>
    </header>

    <p data-offer-command-feedback role="status" aria-live="polite" class="bw-alert" hidden data-saved="{{ __('f07.saved') }}" data-error="{{ __('ui.common.error') }}"></p>

    {{-- Summary Cards --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:.85rem; margin-bottom:1rem;">
        <div class="cu04-card" style="padding:.85rem;">
            <span class="f15-muted">{{ __('f07.section_basic_info') }}</span>
            <div style="margin-top:.35rem; display:grid; gap:.2rem;">
                <div><strong>{{ __('catalog.name_ar') }}:</strong> {{ $offer->name_ar }}</div>
                <div><strong>{{ __('catalog.name_en') }}:</strong> <bdi dir="ltr">{{ $offer->name_en }}</bdi></div>
                <div><strong>{{ __('catalog.name_he') }}:</strong> <bdi dir="rtl">{{ $offer->name_he }}</bdi></div>
            </div>
        </div>

        <div class="cu04-card" style="padding:.85rem;">
            <span class="f15-muted">{{ __('pricing.scope_type') }} & {{ __('f07.placement') }}</span>
            <div style="margin-top:.35rem; display:grid; gap:.25rem;">
                <div><strong>{{ __('pricing.collection_type') }}:</strong> {{ __("pricing.collections.{$offer->collection_type}") }}</div>
                <div><strong>{{ __('pricing.scope_type') }}:</strong> {{ __("pricing.scopes.{$offer->scope_type}") }}</div>
                <div><strong>{{ __('f07.placement') }}:</strong> {{ __('f07.'.$offer->placement) }}</div>
                <div><strong>{{ __('f07.active_targets_count') }}:</strong> {{ $activeAllocations->pluck('variant_id')->unique()->count() }}</div>
            </div>
        </div>

        @foreach(['retail', 'wholesale'] as $aud)
            @if($offer->{$aud.'_enabled'})
                <div class="cu04-card" style="padding:.85rem;">
                    <span class="f15-muted">{{ __('pricing.'.$aud.'_offer') }}</span>
                    <div style="margin-top:.35rem; display:grid; gap:.25rem;">
                        <div>
                            <strong>{{ __('pricing.methods.'.$offer->{$aud.'_method'}) }}:</strong>
                            <bdi dir="ltr">{{ \App\Support\Money::fromAgorot($offer->{$aud.'_value'}) }} {{ $offer->{$aud.'_method'} === 'percentage' ? '%' : '₪' }}</bdi>
                        </div>
                        <div>
                            <strong>{{ __('pricing.direct_discount_mode') }}:</strong>
                            {{ $offer->{$aud.'_with_direct_discount'} ? __('pricing.with_direct_discount') : __('pricing.without_direct_discount') }}
                        </div>
                        <div>
                            <strong>{{ __('media.starts_at') }}:</strong>
                            <bdi dir="ltr">{{ $offer->{$aud.'_starts_at'}?->timezone('Asia/Hebron')->format('Y-m-d H:i') ?? '—' }}</bdi>
                        </div>
                        <div>
                            <strong>{{ __('media.ends_at') }}:</strong>
                            <bdi dir="ltr">{{ $offer->{$aud.'_ends_at'}?->timezone('Asia/Hebron')->format('Y-m-d H:i') ?? '—' }}</bdi>
                        </div>
                        @if($offer->{$aud.'_ends_at'} && $offer->{$aud.'_ends_at'}->isFuture())
                            <div>
                                <strong>{{ __('f07.remaining') }}:</strong>
                                {{ $offer->{$aud.'_ends_at'}->diffForHumans() }}
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    {{-- Statistics --}}
    @can('reports.view')
        <section class="cu04-card" style="margin-bottom:1rem;">
            <details data-offer-statistics data-url="{{ route('admin.offers.statistics', $offer) }}" data-error="{{ __('ui.common.error') }}">
                <summary style="cursor:pointer; font-weight:700;">{{ __('f07.statistics') }}</summary>
                <p class="f15-muted" style="margin-top:.5rem;">{{ __('f07.statistics_basis') }}</p>
                <form method="get" data-offer-statistics-form data-no-pending style="display:flex; gap:.65rem; flex-wrap:wrap; align-items:end; margin-bottom:.75rem;">
                    <label>
                        <span>{{ __('media.starts_at') }}</span>
                        <input type="date" name="date_from" value="{{ now('Asia/Hebron')->startOfMonth()->toDateString() }}" required>
                    </label>
                    <label>
                        <span>{{ __('media.ends_at') }}</span>
                        <input type="date" name="date_to" value="{{ now('Asia/Hebron')->toDateString() }}" required>
                    </label>
                    <button type="submit" class="cu04-btn-primary">{{ __('catalog.filter') }}</button>
                </form>
                <div data-offer-statistics-result data-labels="{{ json_encode(['units'=>__('f07.units'), 'merchandise_agorot'=>__('f07.revenue'), 'discount_agorot'=>__('f07.discount'), 'orders'=>__('f07.orders')]) }}" role="status" aria-live="polite"></div>
            </details>
        </section>
    @endcan

    {{-- Current Active Allocations --}}
    <section class="cu04-card" style="margin-bottom:1rem;">
        <h2 style="margin-top:0; font-size:1.05rem;">{{ __('f07.current_allocations') }} ({{ $activeAllocations->count() }})</h2>
        <x-data-table>
            <x-slot:head>
                <tr>
                    <th>{{ __('catalog.products') }}</th>
                    <th>{{ __('order.variant') }}</th>
                    <th>{{ __('catalog.sku') }}</th>
                    <th>{{ __('ui.common.audience') }}</th>
                    <th>{{ __('f07.original_price') }}</th>
                    <th>{{ __('f07.final_price') }}</th>
                    <th>{{ __('ui.common.status') }}</th>
                </tr>
            </x-slot:head>
            @forelse ($activeAllocations as $alloc)
                @php
                    $v = $alloc->variant;
                    $base = $v?->priceForAudience($alloc->audience);
                    $directAgorot = $base !== null ? \App\Support\Money::applyPercentageDiscount($base, (int) $v->{"{$alloc->audience}_discount_bps"}) : null;
                    $finalAgorot = ($base !== null && $offer->{$alloc->audience.'_enabled'})
                        ? min($directAgorot, $pricing->promotionalPrice($offer->{$alloc->audience.'_with_direct_discount'} ? $directAgorot : $base, $offer->{$alloc->audience.'_method'}, (int) $offer->{$alloc->audience.'_value'}))
                        : $directAgorot;
                @endphp
                <tr>
                    <td>{{ $v?->product?->localized('name') ?? '—' }}</td>
                    <td>{{ $v?->localized('label') ?? '—' }}</td>
                    <td class="bw-col-nowrap"><bdi dir="ltr">{{ $v?->sku ?? '—' }}</bdi></td>
                    <td>{{ __('pricing.'.$alloc->audience.'_offer') }}</td>
                    <td class="bw-col-nowrap"><bdi dir="ltr">{{ $base !== null ? \App\Support\Money::fromAgorot($base).' ₪' : '—' }}</bdi></td>
                    <td class="bw-col-nowrap"><strong style="color:var(--gold, #c59b43);"><bdi dir="ltr">{{ $finalAgorot !== null ? \App\Support\Money::fromAgorot($finalAgorot).' ₪' : '—' }}</bdi></strong></td>
                    <td><x-status-badge status="active" :label="__('ui.common.active')" /></td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="f15-muted">{{ __('f07.no_active_allocations') }}</td>
                </tr>
            @endforelse
        </x-data-table>
    </section>

    {{-- Historical Allocations (server-side paginated, closed by default) --}}
    @if($historicalAllocations->total() > 0)
        <section class="cu04-card">
            <details @if(request()->filled('historical_page')) open @endif>
                <summary style="cursor:pointer; font-weight:700;">{{ __('f07.historical_allocations') }} ({{ $historicalAllocations->total() }})</summary>
                <div style="margin-top:.75rem;">
                    <x-data-table>
                        <x-slot:head>
                            <tr>
                                <th>{{ __('catalog.products') }}</th>
                                <th>{{ __('order.variant') }}</th>
                                <th>{{ __('catalog.sku') }}</th>
                                <th>{{ __('ui.common.audience') }}</th>
                                <th>{{ __('ui.common.replaced_by') }}</th>
                                <th>{{ __('f07.changed_at') }}</th>
                                <th>{{ __('ui.common.status') }}</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($historicalAllocations as $alloc)
                            <tr>
                                <td>{{ $alloc->variant?->product?->localized('name') ?? '—' }}</td>
                                <td>{{ $alloc->variant?->localized('label') ?? '—' }}</td>
                                <td class="bw-col-nowrap"><bdi dir="ltr">{{ $alloc->variant?->sku ?? '—' }}</bdi></td>
                                <td>{{ __('pricing.'.$alloc->audience.'_offer') }}</td>
                                <td>{{ $alloc->replacedBy?->localized('name') ?? '—' }}</td>
                                <td class="bw-col-nowrap"><bdi dir="ltr">{{ $alloc->updated_at?->timezone('Asia/Hebron')->format('Y-m-d H:i') ?? '—' }}</bdi></td>
                                <td><x-status-badge status="stopped" :label="__('f07.inactive_allocation')" /></td>
                            </tr>
                        @endforeach
                    </x-data-table>
                    <div style="margin-top:.75rem;" data-offer-show-pagination>
                        {{ $historicalAllocations->links() }}
                    </div>
                </div>
            </details>
        </section>
    @endif
</div>
