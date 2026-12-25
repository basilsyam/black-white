<x-layout :title="$pageTitle ?? ($seoMetadata['title'] ?? __('catalog.catalog'))" :seo-metadata="$seoMetadata ?? []">
@php
    $labels = [
      'ar' => ['filters'=>'تصفية حسب','clear'=>'مسح الكل','type'=>'نوع المنتج','brand'=>'الماركة','brand_search'=>'ابحث عن ماركة','category'=>'الأقسام','price'=>'السعر','size'=>'الحجم','sort'=>'ترتيب حسب','results'=>'المنتجات','empty'=>'لا توجد منتجات مطابقة للفلاتر.','apply'=>'عرض النتائج','close'=>'إغلاق','error'=>'تعذّر تحديث النتائج. حاول مجددًا.','more'=>'عرض المزيد'],
      'en' => ['filters'=>'Filter by','clear'=>'Clear all','type'=>'Product type','brand'=>'Brand','brand_search'=>'Search brands','category'=>'Categories','price'=>'Price','size'=>'Size','sort'=>'Sort by','results'=>'products','empty'=>'No products match these filters.','apply'=>'Show results','close'=>'Close','error'=>'Could not update results. Please try again.','more'=>'Load more'],
      'he' => ['filters'=>'סינון לפי','clear'=>'נקה הכל','type'=>'סוג מוצר','brand'=>'מותג','brand_search'=>'חיפוש מותג','category'=>'קטגוריות','price'=>'מחיר','size'=>'גודל','sort'=>'מיון לפי','results'=>'מוצרים','empty'=>'לא נמצאו מוצרים התואמים לסינון.','apply'=>'הצגת תוצאות','close'=>'סגירה','error'=>'לא ניתן לעדכן את התוצאות. נסו שוב.','more'=>'הצג עוד'],
    ][app()->getLocale()];
    $heading = $collection === 'all' ? __('catalog.all_products') : ($collection === 'brand' ? $brand->localized('name') : __('catalog.'.$collection));
@endphp
<div class="f05" data-catalog data-error="{{ $labels['error'] }}">
  <nav class="f05-breadcrumb"><a href="{{ route('home') }}">{{ __('ui.home') }}</a> / <span>{{ $heading }}</span></nav>
  <div class="f05-heading"><h1>{{ $heading }}</h1><button class="f05-mobile-filter" type="button" data-open-filters>{{ $labels['filters'] }}</button></div>
  @if($collection === 'all')
    <nav class="f05-collections" aria-label="{{ $labels['type'] }}">
      <a href="{{ route('catalog.index') }}" aria-current="page">{{ __('catalog.all_products') }}</a>
      <a href="{{ route('catalog.offers') }}">{{ __('catalog.offers') }}</a>
      <a href="{{ route('catalog.perfumes') }}">{{ __('catalog.perfumes') }}</a>
      <a href="{{ route('catalog.gift_boxes') }}">{{ __('catalog.gift_boxes') }}</a>
      <a href="{{ route('catalog.bakhoor') }}">{{ __('catalog.bakhoor') }}</a>
    </nav>
  @endif
  <div class="f05-layout">
    <aside class="f05-sidebar" data-filter-container>
      <div class="f05-filter-title"><strong>{{ $labels['filters'] }}</strong><a href="{{ url()->current() }}">{{ $labels['clear'] }}</a><button class="f05-close" type="button" data-close-filters aria-label="{{ $labels['close'] }}"><x-f01-icon name="close" /></button></div>
      <form method="get" action="{{ url()->current() }}" data-filter-form>
        @if(request('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
        @if($collection === 'all')<details open><summary>{{ $labels['type'] }}</summary><select name="type" aria-label="{{ $labels['type'] }}"><option value="">{{ __('catalog.all_products') }}</option><option value="perfume" @selected(request('type') === 'perfume')>{{ __('catalog.perfumes') }}</option><option value="gift_box" @selected(request('type') === 'gift_box')>{{ __('catalog.gift_boxes') }}</option><option value="bakhoor" @selected(request('type') === 'bakhoor')>{{ __('catalog.bakhoor') }}</option></select></details>@endif
        <details open><summary>{{ $labels['sort'] }}</summary><select name="sort"><option value="order">{{ __('catalog.sort_order') }}</option><option value="newest" @selected(request('sort') === 'newest')>{{ __('ui.common.newest') }}</option><option value="price_asc" @selected(request('sort') === 'price_asc')>{{ __('ui.common.price_asc') }}</option><option value="price_desc" @selected(request('sort') === 'price_desc')>{{ __('ui.common.price_desc') }}</option></select></details>
        <details open><summary>{{ $labels['brand'] }}</summary><input type="search" data-brand-search placeholder="{{ $labels['brand_search'] }}" aria-label="{{ $labels['brand_search'] }}"><div class="f05-options">@foreach($brands as $option)<label data-brand-option><input type="checkbox" name="brands[]" value="{{ $option->id }}" @checked(in_array((string)$option->id, array_map('strval', (array)request('brands', [])), true))><bdi>{{ $option->localized('name') }}</bdi></label>@endforeach</div></details>
        <details><summary>{{ $labels['category'] }}</summary><select name="category_id"><option value="">{{ __('catalog.all_products') }}</option>@foreach($categories as $option)<option value="{{ $option->id }}" @selected(request('category_id') == $option->id)>{{ $option->localized('name') }}</option>@endforeach</select></details>
        <details><summary>{{ $labels['price'] }}</summary><div class="f05-prices"><input type="number" min="0" max="10000000" step="0.01" name="min_price" value="{{ request('min_price') }}" placeholder="{{ __('ui.common.min') }}" aria-label="{{ __('ui.common.min') }}"><input type="number" min="0" max="10000000" step="0.01" name="max_price" value="{{ request('max_price') }}" placeholder="{{ __('ui.common.max') }}" aria-label="{{ __('ui.common.max') }}"></div></details>
        <details><summary>{{ $labels['size'] }}</summary><input name="variant_label" value="{{ request('variant_label') }}" aria-label="{{ $labels['size'] }}"></details>
        <details><summary>{{ __('catalog.available') }}</summary><select name="availability"><option value="">—</option><option value="available" @selected(request('availability') === 'available')>{{ __('catalog.available') }}</option><option value="sold_out" @selected(request('availability') === 'sold_out')>{{ __('catalog.sold_out') }}</option></select></details>
        <button type="submit">{{ $labels['apply'] }}</button>
      </form>
    </aside>
    <section class="f05-content"><div data-filter-message role="status" aria-live="polite"></div><div data-catalog-results>@include('catalog.storefront.results')</div></section>
  </div>
</div>
</x-layout>
