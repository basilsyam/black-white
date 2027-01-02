<x-admin-layout :title="__('cu04.title')">
    <div class="cu04-admin" data-cu04
        data-base="{{ url('/admin/homepage-sections') }}" data-offset="{{ ($sections->firstItem() ?? 1) - 1 }}"
        data-search="{{ route('admin.homepage-sections.search') }}"
        data-saved="{{ __('cu04.saved') }}" data-error="{{ __('cu04.error') }}"
        data-confirm="{{ __('cu04.confirm_delete') }}" data-unsaved="{{ __('cu04.unsaved') }}"
        data-empty="{{ __('cu04.empty') }}"
        data-replace-label="{{ __('cu04.replace_image') }}"
        data-remove-label="{{ __('cu04.remove_image') }}">
        <div class="cu04-header-bar">
            <h1>{{ __('cu04.title') }}</h1>
            <button type="button" class="admin-btn" data-new>{{ __('cu04.add') }}</button>
        </div>
        <p role="status" aria-live="polite" class="cu04-status-msg" data-status></p>
        <div class="cu04-list" data-list>
            @foreach($sections as $section)
                @php
                    $statusKey = $section->statusKey();
                @endphp
                <div class="cu04-row" data-id="{{ $section->id }}" data-system-key="{{ $section->system_key }}">
                    <div class="cu04-row-main">
                        <strong class="cu04-row-title">
                            @if($section->isCore())
                                <span class="cu04-lock" title="{{ __('cu04.core_lock') }}" aria-label="{{ __('cu04.core_lock') }}">🔒</span>
                            @endif
                            {{ $section->title() }}
                        </strong>
                        <div class="cu04-row-meta">
                            <span class="cu04-badge cu04-badge--{{ $statusKey }}">{{ __("cu04.status_{$statusKey}") }}</span>
                            <span class="cu04-badge cu04-badge--source">{{ __("cu04.{$section->source}") }}</span>
                            @if(in_array($section->source, ['manual', 'mixed'], true))
                                <span class="cu04-count">{{ $section->products_count }} {{ __('cu04.manual_count_label') }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="cu04-row-actions">
                        <button type="button" data-edit>{{ __('catalog.edit') }}</button>
                        <button type="button" data-up aria-label="{{ __('cu04.up') }}">↑</button>
                        <button type="button" data-down aria-label="{{ __('cu04.down') }}">↓</button>
                        @unless($section->isCore())
                            <button type="button" class="cu04-btn-danger" data-delete>{{ __('cu04.delete') }}</button>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
        {{ $sections->links() }}

        <form data-editor hidden enctype="multipart/form-data" class="cu04-editor-form">
            @csrf
            <div class="cu04-cards-grid">
                <section class="cu04-card">
                    <h2 class="cu04-card-title">{{ __('cu04.basic_info') }}</h2>
                    <div class="cu04-form-grid">
                        @foreach(['ar', 'en', 'he'] as $locale)
                            <label>{{ __('cu04.name') }} ({{ strtoupper($locale) }})
                                <input name="name_{{ $locale }}" dir="{{ $locale === 'en' ? 'ltr' : 'rtl' }}" required maxlength="160">
                            </label>
                        @endforeach
                        <label>{{ __('cu04.source') }}
                            <select name="source">
                                @foreach(['manual', 'automatic', 'mixed', 'system'] as $source)
                                    <option value="{{ $source }}">{{ __("cu04.{$source}") }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label data-type-wrap>{{ __('cu04.type') }}
                            <select name="product_type"><option value="">{{ __('cu04.all') }}</option>
                                @foreach(\App\Models\Product::TYPES as $type)
                                    <option value="{{ $type }}">{{ __("cu04.type_{$type}") }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </section>

                <section class="cu04-card">
                    <h2 class="cu04-card-title">{{ __('cu04.display_settings') }}</h2>
                    <div class="cu04-form-grid">
                        <label>{{ __('cu04.sort') }}
                            <select name="product_sort">
                                @foreach(['manual','newest','price_asc','price_desc','bestselling'] as $sort)
                                    <option value="{{ $sort }}">{{ __("cu04.sort_{$sort}") }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>{{ __('cu04.limit') }} <input type="number" name="product_limit" min="1" max="48" value="12" required></label>
                        <label>{{ __('cu04.order') }} <input type="number" name="sort_order" value="0" required></label>
                        <div class="cu04-checks">
                            <label class="cu04-check"><input type="checkbox" name="is_active" checked> {{ __('cu04.active') }}</label>
                            <label class="cu04-check"><input type="checkbox" name="show_title" checked> {{ __('cu04.show_title') }}</label>
                        </div>
                    </div>
                    <details class="cu04-schedule-details">
                        <summary>{{ __('cu04.schedule_settings') }}</summary>
                        <div class="cu04-form-grid cu04-form-grid--2">
                            <label>{{ __('cu04.start') }} <input type="datetime-local" name="starts_at"></label>
                            <label>{{ __('cu04.end') }} <input type="datetime-local" name="ends_at"></label>
                        </div>
                    </details>
                </section>
            </div>

            <fieldset class="cu04-card" data-filters>
                <legend>{{ __('cu04.filters') }}</legend>
                <div class="cu04-picker-grid">
                    <div class="cu04-check-picker" data-check-picker="category_ids">
                        <div class="cu04-check-picker__head">
                            <strong>{{ __('catalog.categories') }}</strong>
                            <span class="cu04-badge" data-picker-count>(0)</span>
                        </div>
                        <input type="search" class="cu04-picker-search-input" data-picker-search placeholder="{{ __('cu04.search') }}">
                        <div class="cu04-check-list" data-picker-list>
                            @php
                                $catParents = $categories->whereNull('parent_id');
                                $catChildren = $categories->whereNotNull('parent_id')->groupBy('parent_id');
                            @endphp
                            @foreach($catParents as $parent)
                                <label class="cu04-check-item" data-label="{{ mb_strtolower($parent->localized('name')) }}">
                                    <input type="checkbox" name="filters[category_ids][]" value="{{ $parent->id }}" data-parent-id="{{ $parent->id }}">
                                    <span>{{ $parent->localized('name') }}</span>
                                </label>
                                @foreach($catChildren->get($parent->id, collect()) as $child)
                                    <label class="cu04-check-item cu04-check-item--child" data-label="{{ mb_strtolower($parent->localized('name').' '.$child->localized('name')) }}">
                                        <input type="checkbox" name="filters[category_ids][]" value="{{ $child->id }}" data-child-of="{{ $parent->id }}">
                                        <span>↳ {{ $child->localized('name') }}</span>
                                    </label>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                    <div class="cu04-check-picker" data-check-picker="brand_ids">
                        <div class="cu04-check-picker__head">
                            <strong>{{ __('catalog.brands') }}</strong>
                            <span class="cu04-badge" data-picker-count>(0)</span>
                        </div>
                        <input type="search" class="cu04-picker-search-input" data-picker-search placeholder="{{ __('cu04.search') }}">
                        <div class="cu04-check-list" data-picker-list>
                            @foreach($brands as $brand)
                                <label class="cu04-check-item" data-label="{{ mb_strtolower($brand->localized('name')) }}">
                                    <input type="checkbox" name="filters[brand_ids][]" value="{{ $brand->id }}">
                                    <span>{{ $brand->localized('name') }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="cu04-form-grid cu04-form-grid--2">
                    <label>{{ __('cu04.min_price') }} <input type="number" step=".01" min="0" name="filters[min_price]"></label>
                    <label>{{ __('cu04.max_price') }} <input type="number" step=".01" min="0" name="filters[max_price]"></label>
                </div>
            </fieldset>

            <fieldset class="cu04-card" data-manual>
                <legend>{{ __('cu04.products') }} <span class="cu04-badge" data-count></span></legend>
                <div class="cu04-picker-grid">
                    <div class="cu04-picker-search">
                        <input type="search" data-query placeholder="{{ __('cu04.search') }}">
                        <div class="cu04-results" data-results></div>
                        <button type="button" data-more hidden>{{ __('cu04.more') }}</button>
                    </div>
                    <div class="cu04-selected-list" data-selected></div>
                </div>
            </fieldset>

            <fieldset class="cu04-card">
                <legend>{{ __('cu04.banner') }}</legend>
                <div class="cu04-form-grid">
                    <label>{{ __('cu04.banner_mode') }}
                        <select name="banner_mode">
                            @foreach(['image','title','both'] as $mode)
                                <option value="{{ $mode }}">{{ __("cu04.mode_{$mode}") }}</option>
                            @endforeach
                        </select>
                    </label>
                    @foreach(['ar', 'en', 'he'] as $locale)
                        <label>{{ __('cu04.banner_tagline') }} ({{ strtoupper($locale) }})
                            <input name="banner_tagline_{{ $locale }}" dir="{{ $locale === 'en' ? 'ltr' : 'rtl' }}" maxlength="255">
                        </label>
                    @endforeach
                </div>
                <div class="cu04-images-grid" data-images>
                    @foreach(['desktop' => '2172 × 724 px', 'tablet' => '1440 × 480 px', 'mobile' => '720 × 240 px'] as $device => $dims)
                        <div class="cu04-image-slot" data-image-slot="{{ $device }}">
                            <div class="cu04-image-slot__head">
                                <span>{{ __("cu04.device_{$device}") }}</span>
                                <small>{{ $dims }} · 3:1</small>
                            </div>
                            <div class="cu04-image-slot__preview" data-preview="{{ $device }}" hidden>
                                <img src="" alt="" width="240" height="80">
                                <button type="button" class="cu04-btn-remove" data-remove-image="{{ $device }}">{{ __('cu04.remove_image') }}</button>
                            </div>
                            <input type="file" name="images[{{ $device }}]" accept="image/jpeg,image/png,image/webp" data-file-input="{{ $device }}">
                            <input type="hidden" name="remove_images[{{ $device }}]" value="0" data-remove-flag="{{ $device }}">
                        </div>
                    @endforeach
                </div>
            </fieldset>

            <div class="cu04-editor-actions">
                <button type="submit" class="admin-btn">{{ __('catalog.save') }}</button>
                <button type="button" data-close>{{ __('cu04.close') }}</button>
            </div>
        </form>
    </div>
</x-admin-layout>
