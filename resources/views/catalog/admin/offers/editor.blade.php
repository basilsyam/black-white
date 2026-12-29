<h2>{{ $offer?->exists ? __('catalog.edit') : __('catalog.create') }} — {{ __('pricing.offers') }}</h2>
@if(!empty($quickProductId))<p><strong>{{ $offer->products->first()?->localized('name') }}</strong></p>@endif
<form method="post" action="{{ $offer?->exists ? route('admin.offers.update', $offer) : route('admin.offers.store') }}" data-offer-form data-preview-url="{{ route('admin.offers.preview') }}" data-target-url="{{ route('admin.offers.targets') }}" data-saved="{{ __('f07.saved') }}" data-error="{{ __('ui.common.error') }}">
    @csrf
    @if(!empty($quickProductId))<input type="hidden" name="quick_product_id" value="{{ $quickProductId }}">@endif
    <input type="hidden" name="f07_contract" value="1">
    @unless($offer?->exists)<input type="hidden" name="command_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">@endunless
    @if($offer?->exists) @method('PATCH') <input type="hidden" name="version" value="{{ $offer->version }}"><input type="hidden" name="exclude_offer_id" value="{{ $offer->id }}"> @endif
    <input type="hidden" name="business_timezone" value="1">
    @foreach(['ar','en','he'] as $loc)
        <label>{{ __('catalog.name_'.$loc) }}<input name="name_{{ $loc }}" value="{{ old('name_'.$loc, $offer?->{'name_'.$loc}) }}" required maxlength="160"></label>
    @endforeach
    <input type="hidden" name="collection_type" value="{{ $offer?->collection_type ?? 'offer' }}">
    <label>{{ __('pricing.scope_type') }}<select name="scope_type" data-offer-scope>
        @foreach(!empty($quickProductId) ? ['products','variants'] : \App\Models\Offer::SCOPE_TYPES as $scope)<option value="{{ $scope }}" @selected(old('scope_type', $offer?->scope_type ?? 'products') === $scope)>{{ __('pricing.scopes.'.$scope) }}</option>@endforeach
    </select></label>
    <div data-offer-targets>
        <label>{{ __('f07.search') }}<input type="search" data-offer-search maxlength="120"></label>
        <div data-offer-selected>
            @foreach(['products'=>'product_ids','variants'=>'variant_ids','brands'=>'brand_ids','categories'=>'category_ids'] as $relation=>$field)
                @foreach($offer?->{$relation} ?? [] as $target)<label><input type="checkbox" name="{{ $field }}[]" value="{{ $target->id }}" checked><bdi>{{ $target->localized($relation === 'variants' ? 'label' : 'name') }}</bdi></label>@endforeach
            @endforeach
        </div>
        <div data-offer-options></div>
        <button type="button" data-offer-more hidden>{{ __('f05.more') === 'f05.more' ? __('f07.targets') : __('f05.more') }}</button>
    </div>
    <fieldset data-offer-types hidden><legend>{{ __('catalog.product_type') }}</legend>@foreach(\App\Models\Product::TYPES as $type)<label><input type="checkbox" name="scope_product_types[]" value="{{ $type }}" @checked(in_array($type, $offer?->scope_product_types ?? []))>{{ __('catalog.types.'.$type) }}</label>@endforeach</fieldset>
    <label>{{ __('f07.placement') }}<select name="placement">@foreach(['offers_only','home_and_offers'] as $place)<option value="{{ $place }}" @selected(old('placement', $offer?->placement ?? 'offers_only') === $place)>{{ __('f07.'.$place) }}</option>@endforeach</select></label>
    <div class="admin-note" role="note">
        <span>• {{ __('f07.placement_help') }}</span>
        <span>• {{ __('f07.timezone') }}</span>
    </div>
    @include('catalog.admin.offers.audiences')
    <p data-offer-overlap>{{ __('f07.overlap') }}</p>
    <label><input type="checkbox" name="review_replacements" value="1">{{ __('f07.acknowledge') }}</label>
    <button type="button" data-offer-preview>{{ __('f07.preview') }}</button>
    <div data-offer-preview-result role="status" aria-live="polite"></div>
    <label>{{ __('ui.common.status') }}<select name="status">@foreach(['draft','active','stopped'] as $state)<option value="{{ $state }}" @selected(old('status', $offer?->status ?? 'draft') === $state)>{{ __('f07.'.$state) }}</option>@endforeach</select></label>
    <button type="submit">{{ __('catalog.save') }}</button>
    <div data-offer-feedback role="status" aria-live="polite"></div>
</form>

