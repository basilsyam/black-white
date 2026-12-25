@php
    $isWholesale = $audience === 'wholesale';
    $listTitle = $isWholesale ? __('promotional_offers.storefront.wholesale_title') : __('promotional_offers.storefront.retail_title');
@endphp
<x-layout :title="$offer['name']">
    <div class="po-page po-detail" data-promotional-offer-detail data-offer-id="{{ $offer['id'] }}">
        <nav class="f05-breadcrumb" aria-label="{{ __('ui.admin_ui.breadcrumb') }}">
            <a href="{{ route('home') }}">{{ __('ui.home') }}</a> /
            <a href="{{ route('promotional-offers.index') }}">{{ $listTitle }}</a> /
            <span><bdi>{{ $offer['name'] }}</bdi></span>
        </nav>

        <section class="po-hero-card" aria-labelledby="po-detail-title">
            <div class="po-hero-card__media">
                @if(!empty($offer['image']['detail_url']))
                    <img src="{{ $offer['image']['detail_url'] }}" alt="{{ $offer['image']['alt'] }}" width="600" height="600" decoding="async">
                @else
                    <div class="po-card__fallback po-card__fallback--large">
                        <x-f01-icon name="offers" />
                        <span>{{ $offer['offer_type_label'] }}</span>
                    </div>
                @endif
            </div>

            <div class="po-hero-card__content">
                <div class="po-card__badges">
                    <span class="po-pill po-pill--gold">{{ $offer['offer_type_label'] }}</span>
                    <span class="po-pill {{ $isWholesale ? 'po-pill--dark' : '' }}">{{ $offer['audience_label'] }}</span>
                </div>

                <h1 id="po-detail-title"><bdi>{{ $offer['name'] }}</bdi></h1>
                <p class="po-detail__headline"><strong><bdi>{{ $offer['headline'] }}</bdi></strong></p>

                @if($offer['description'] !== '')
                    <p class="po-detail__description"><bdi>{{ $offer['description'] }}</bdi></p>
                @endif

                @unless(config('promotions.cart_calculation_enabled', true))
                    <aside class="po-notice">
                        <strong>{{ __('promotional_offers.storefront.stage2_notice_title') }}:</strong>
                        <span>{{ __('promotional_offers.storefront.stage2_notice_body') }}</span>
                    </aside>
                @else
                    <section class="po-interactive-box"
                        data-offer-interactive="{{ json_encode($offer['interactive_config'] ?? [], JSON_THROW_ON_ERROR) }}"
                        data-ready-text="{{ __('promotional_offers.cart.progress_ready') }}"
                        data-need-more-template="{{ __('promotional_offers.cart.progress_need_more', ['current' => '__CUR__', 'required' => '__REQ__', 'remaining' => '__REM__']) }}"
                        data-bundle-ready-text="{{ __('promotional_offers.cart.progress_bundle_ready') }}"
                        data-bundle-missing-text="{{ __('promotional_offers.cart.progress_bundle_missing') }}"
                        data-bundle-added-text="{{ __('promotional_offers.cart.bundle_added') }}"
                        data-limit-error-text="{{ __('catalog.perfume_limit') }}"
                        data-sold-out-text="{{ __('catalog.sold_out') }}"
                    >
                        <h2>{{ __('promotional_offers.cart.progress_heading') }}</h2>
                        <p class="po-progress-msg" data-offer-progress-msg role="status" aria-live="polite"></p>

                        @if($offer['offer_type'] === 'fixed_price_bundle' && !empty($offer['interactive_config']['bundle_builder']))
                            <div class="po-bundle-builder" data-offer-bundle-builder>
                                @foreach($offer['interactive_config']['bundle_builder'] as $bIdx => $bRow)
                                    <div class="po-bundle-builder__row">
                                        <span><strong><bdi>{{ $bRow['quantity'] }} × {{ $bRow['title'] }}</bdi></strong></span>
                                        @if(empty($bRow['options']))
                                            <span class="po-status po-status--out">{{ __('catalog.sold_out') }}</span>
                                        @else
                                            <select data-bundle-variant-pick data-qty="{{ $bRow['quantity'] }}" aria-label="{{ $bRow['title'] }}">
                                                @foreach($bRow['options'] as $opt)
                                                    <option value="{{ $opt['variant_id'] }}" data-product-id="{{ $opt['product_id'] }}" data-max="{{ $opt['max_qty'] }}">{{ $opt['label'] }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </div>
                                @endforeach
                                <button type="button" class="po-card__cta" data-bundle-add-btn>{{ __('promotional_offers.cart.add_bundle_to_cart') }}</button>
                            </div>
                        @endif

                        @if($offer['offer_type'] === 'buy_x_get_y_gift' && !empty($offer['interactive_config']['gift_options']))
                            <div class="po-gift-picker" data-offer-gift-picker>
                                <label for="po-offer-gift-select"><strong>{{ __('promotional_offers.cart.choose_gift_heading') }}</strong></label>
                                <div class="po-gift-picker__controls">
                                    <select id="po-offer-gift-select" data-offer-gift-select>
                                        @foreach($offer['interactive_config']['gift_options'] as $gOpt)
                                            <option value="{{ $gOpt['variant_id'] }}">{{ $gOpt['label'] }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="po-btn-outline" data-offer-gift-save>{{ __('promotional_offers.cart.choose_gift_button') }}</button>
                                </div>
                                <small data-offer-gift-saved hidden>{{ __('promotional_offers.cart.gift_selected_label') }}</small>
                            </div>
                        @endif

                        <div class="po-interactive-footer">
                            <a class="po-btn-outline" href="{{ route('cart.index') }}">{{ __('promotional_offers.cart.go_to_cart') }}</a>
                            <small class="po-muted">{{ __('promotional_offers.cart.stock_not_reserved_hint') }}</small>
                        </div>
                    </section>
                @endunless
            </div>
        </section>

        <section class="po-rules-panel" aria-labelledby="po-terms-heading">
            <h2 id="po-terms-heading">{{ __('promotional_offers.storefront.terms_heading') }}</h2>

            <div class="po-rules-grid">
                <div class="po-rule-box">
                    <h3>{{ __('promotional_offers.storefront.schedule_heading') }}</h3>
                    <ul>
                        @if(!empty($offer['starts_at_display']))
                            <li><bdi>{{ __('promotional_offers.storefront.starts_from', ['date' => $offer['starts_at_display']]) }}</bdi></li>
                        @endif
                        @if(!empty($offer['ends_at_display']))
                            <li><bdi>{{ __('promotional_offers.storefront.valid_until', ['date' => $offer['ends_at_display']]) }}</bdi></li>
                        @else
                            <li>{{ __('promotional_offers.storefront.ongoing') }}</li>
                        @endif
                    </ul>
                </div>

                <div class="po-rule-box">
                    <h3>{{ __('promotional_offers.storefront.limits_heading') }}</h3>
                    <ul>
                        <li>{{ $offer['can_repeat'] ? __('promotional_offers.storefront.repeatable_badge') : __('promotional_offers.storefront.single_apply_badge') }}</li>
                        @if($offer['max_uses_per_customer'] !== null)
                            <li><bdi>{{ __('promotional_offers.storefront.per_customer_limit_value', ['count' => $offer['max_uses_per_customer']]) }}</bdi></li>
                        @else
                            <li>{{ __('promotional_offers.storefront.no_customer_limit') }}</li>
                        @endif
                        @if($offer['max_total_uses'] !== null)
                            <li><bdi>{{ __('promotional_offers.storefront.total_limit_value', ['count' => $offer['max_total_uses']]) }}</bdi></li>
                        @endif
                    </ul>
                </div>

                <div class="po-rule-box">
                    <h3>{{ __('promotional_offers.storefront.coupons_heading') }}</h3>
                    <p>{{ $offer['allow_with_coupons'] ? __('promotional_offers.storefront.coupons_allowed_badge') : __('promotional_offers.storefront.coupons_blocked_badge') }}</p>
                </div>
            </div>

            @if(!empty($offer['qualifying_chips']))
                <div class="po-scope-strip">
                    <strong>{{ __('promotional_offers.storefront.eligible_items') }} ({{ $offer['qualifying_scope_label'] }}):</strong>
                    <div class="po-chips">
                        @foreach($offer['qualifying_chips'] as $chip)
                            @if(!empty($chip['url']))
                                <a class="po-chip po-chip--link" href="{{ $chip['url'] }}"><bdi>{{ $chip['label'] }}</bdi></a>
                            @else
                                <span class="po-chip"><bdi>{{ $chip['label'] }}</bdi></span>
                            @endif
                        @endforeach
                    </div>
                </div>
            @elseif(!empty($offer['qualifying_scope_label']))
                <div class="po-scope-strip">
                    <strong>{{ __('promotional_offers.storefront.eligible_items') }}:</strong>
                    <span>{{ $offer['qualifying_scope_label'] }}</span>
                </div>
            @endif
        </section>

        @if($offer['offer_type'] === 'fixed_price_bundle')
            <section class="po-rules-panel" aria-labelledby="po-bundle-heading">
                <h2 id="po-bundle-heading">{{ __('promotional_offers.storefront.bundle_components_heading') }}</h2>
                <ul class="po-bundle-list">
                    @foreach($offer['bundle_components'] as $component)
                        <li class="po-bundle-item">
                            <div class="po-bundle-item__main">
                                <span class="po-pill po-pill--gold"><bdi>{{ __('promotional_offers.storefront.qty_unit', ['qty' => $component['quantity']]) }}</bdi></span>
                                @if(!empty($component['product_url']))
                                    <a href="{{ $component['product_url'] }}">
                                        <strong><bdi>{{ $component['product_name'] }}</bdi></strong>
                                    </a>
                                @else
                                    <strong><bdi>{{ $component['product_name'] }}</bdi></strong>
                                @endif
                                @if(!empty($component['variant_label']))
                                    <span>— <bdi>{{ $component['variant_label'] }}</bdi></span>
                                @endif
                            </div>
                            <div class="po-bundle-item__meta">
                                @if($component['unit_price'] !== null)
                                    <span>{{ __('promotional_offers.storefront.unit_price_label') }}: <strong><bdi>{{ $component['unit_price'] }} ₪</bdi></strong></span>
                                @endif
                                @if($component['availability'] === 'wholesale_unavailable')
                                    <span class="po-status po-status--out">{{ __('f18.wholesale_unavailable') }}</span>
                                @elseif($component['availability'] === 'coming_soon')
                                    <span class="po-status">{{ __('catalog.coming_soon') }}</span>
                                @elseif($component['availability'] === 'sold_out')
                                    <span class="po-status po-status--out">{{ __('catalog.sold_out') }}</span>
                                @else
                                    <span class="po-status po-status--ok">{{ __('catalog.available') }}</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>

            @if($offer['bundle_products']->isNotEmpty())
                <section class="po-products-section" aria-labelledby="po-bundle-products-heading">
                    <h2 id="po-bundle-products-heading">{{ __('promotional_offers.storefront.bundle_products_heading') }}</h2>
                    <div class="f05-grid">
                        @foreach($offer['bundle_products'] as $productItem)
                            <x-product-card :item="$productItem" />
                        @endforeach
                    </div>
                </section>
            @endif
        @endif

        @if($offer['offer_type'] === 'buy_x_get_y_gift' && !empty($offer['gift_details']))
            @php($gift = $offer['gift_details'])
            <section class="po-rules-panel" aria-labelledby="po-gift-heading">
                <h2 id="po-gift-heading">{{ __('promotional_offers.storefront.gift_heading') }}</h2>
                <ul class="po-gift-rules">
                    <li><strong>{{ __('promotional_offers.fields.gift_source') }}:</strong> <bdi>{{ $gift['source_label'] }}</bdi></li>
                    <li><strong>{{ __('promotional_offers.fields.gift_selection_mode') }}:</strong> <bdi>{{ $gift['selection_mode_label'] }}</bdi></li>
                    <li><strong>{{ __('promotional_offers.fields.gift_price_comparison_basis') }}:</strong> <bdi>{{ $gift['comparison_basis_label'] }}</bdi></li>
                    <li><strong>{{ __('promotional_offers.fields.gift_selection_priority') }}:</strong> <bdi>{{ $gift['priority_label'] }}</bdi></li>
                    @if($gift['min_price'] !== null || $gift['max_price'] !== null)
                        <li>
                            <bdi>{{ __('promotional_offers.preview.gift_price_range_line', [
                                'min' => $gift['min_price'] !== null ? $gift['min_price'].' ₪' : '—',
                                'max' => $gift['max_price'] !== null ? $gift['max_price'].' ₪' : '—',
                            ]) }}</bdi>
                        </li>
                    @endif
                    @if($gift['must_not_exceed_bought_price'])
                        <li>{{ __('promotional_offers.preview.gift_cap_bought_price') }}</li>
                    @endif
                </ul>

                @if($gift['source'] === 'same_as_qualifying')
                    <p class="po-muted">{{ __('promotional_offers.storefront.gift_pool_same') }}</p>
                @elseif(!empty($gift['chips']))
                    <div class="po-chips">
                        @foreach($gift['chips'] as $chip)
                            @if(!empty($chip['url']))
                                <a class="po-chip po-chip--link" href="{{ $chip['url'] }}"><bdi>{{ $chip['label'] }}</bdi></a>
                            @else
                                <span class="po-chip"><bdi>{{ $chip['label'] }}</bdi></span>
                            @endif
                        @endforeach
                    </div>
                @endif

                <p class="po-disclaimer" role="note">{{ __('promotional_offers.storefront.gift_disclaimer') }}</p>
            </section>
        @endif

        @if($offer['qualifying_products'] !== null)
            <section class="po-products-section" aria-labelledby="po-qualifying-products-heading">
                <h2 id="po-qualifying-products-heading">{{ __('promotional_offers.storefront.qualifying_products_heading') }}</h2>
                @if($offer['qualifying_products']->isEmpty())
                    <p class="po-empty">{{ __('promotional_offers.storefront.no_matching_products') }}</p>
                @else
                    <div class="f05-grid">
                        @foreach($offer['qualifying_products'] as $productItem)
                            <x-product-card :item="$productItem" />
                        @endforeach
                    </div>
                    {{ $offer['qualifying_products']->links() }}
                @endif
            </section>
        @endif

        @if($offer['gift_products'] !== null)
            <section class="po-products-section" aria-labelledby="po-gift-products-heading">
                <h2 id="po-gift-products-heading">{{ __('promotional_offers.storefront.gift_products_heading') }}</h2>
                @if($offer['gift_products']->isEmpty())
                    <p class="po-empty">{{ __('promotional_offers.storefront.no_matching_products') }}</p>
                @else
                    <div class="f05-grid">
                        @foreach($offer['gift_products'] as $productItem)
                            <x-product-card :item="$productItem" />
                        @endforeach
                    </div>
                    {{ $offer['gift_products']->links() }}
                @endif
            </section>
        @endif
    </div>
</x-layout>
