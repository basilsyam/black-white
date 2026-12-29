<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Money;
use App\Support\RequestSchema;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CatalogService
{
    private ?bool $hasOfferPlacement = null;

    public function __construct(
        private PricingService $pricing,
        private OfferService $offers
    ) {}

    public function createBrand(array $data): Brand
    {
        return Brand::create($data);
    }

    public function homeOfferItems(string $audience): Collection
    {
        if (! $this->hasOfferPlacement()) {
            return collect();
        }

        return $this->storefrontQuery([], 'home_offers', $audience)->limit(18)->get()
            ->map(fn (Product $product) => $this->presentProduct($product, $audience))
            ->filter(fn (array $item) => collect($item['variants'])->contains(fn ($variant) => $variant['has_discount'] && $variant['offer_placement'] === 'home_and_offers'))
            ->values();
    }

    public function homeOfferBoundary(string $audience): ?string
    {
        if (! $this->hasOfferPlacement()) {
            return null;
        }
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $query = Offer::query()->where('status', 'active')->where('placement', 'home_and_offers')
            ->where($audience.'_enabled', true)->where($audience.'_active', true)
            ->whereHas('allocations', fn (Builder $q) => $q->where('audience', $audience)->where('is_active', true)
                ->whereHas('variant.product', fn (Builder $p) => $p->published()));
        $start = (clone $query)->where($audience.'_starts_at', '>', now())->min($audience.'_starts_at');
        $end = (clone $query)->where($audience.'_ends_at', '>', now())->min($audience.'_ends_at');
        $next = collect([$start, $end])->filter()->sort()->first();

        return $next ? Carbon::parse($next)->toIso8601String() : null;
    }

    private function hasOfferPlacement(): bool
    {
        return $this->hasOfferPlacement ??= RequestSchema::hasColumn('offers', 'placement');
    }

    public function updateBrand(Brand $brand, array $data): Brand
    {
        $brand->update($data);

        return $brand->refresh();
    }

    public function archiveBrand(Brand $brand): void
    {
        $brand->delete();
    }

    public function restoreBrand(int $brandId): Brand
    {
        $brand = Brand::withTrashed()->findOrFail($brandId);
        $brand->restore();

        return $brand;
    }

    public function createCategory(array $data): Category
    {
        return Category::create($data);
    }

    public function updateCategory(Category $category, array $data): Category
    {
        if (isset($data['parent_id']) && (int) $data['parent_id'] === $category->id) {
            throw ValidationException::withMessages([
                'parent_id' => __('catalog.validation.self_parent'),
            ]);
        }

        if (isset($data['parent_id']) && $this->isDescendant($category, (int) $data['parent_id'])) {
            throw ValidationException::withMessages([
                'parent_id' => __('catalog.validation.circular_parent'),
            ]);
        }

        $category->update($data);

        return $category->refresh();
    }

    public function archiveCategory(Category $category): void
    {
        $category->delete();
    }

    public function restoreCategory(int $categoryId): Category
    {
        $category = Category::withTrashed()->findOrFail($categoryId);
        $category->restore();

        return $category;
    }

    public function createProduct(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $categoryIds = $data['category_ids'] ?? [];
            $variants = $data['variants'] ?? [];
            unset($data['category_ids'], $data['variants']);

            $data['specifications'] = $this->filterSpecifications(
                $data['product_type'],
                $data['specifications'] ?? []
            );

            if (($data['publication_status'] ?? null) === 'published') {
                $data['published_at'] = $data['published_at'] ?? now();
            }

            $product = Product::create($data);

            if ($categoryIds !== []) {
                $product->categories()->sync($categoryIds);
            }

            foreach ($variants as $index => $variantData) {
                $this->createVariant($product, $variantData, $index);
            }

            return $product->load(['brand', 'categories', 'variants']);
        });
    }

    public function updateProduct(Product $product, array $data, ?int $expectedVersion = null): Product
    {
        return DB::transaction(function () use ($product, $data, $expectedVersion) {
            /** @var Product $locked */
            $locked = Product::withTrashed()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $categoryIds = $data['category_ids'] ?? null;
            unset($data['category_ids'], $data['version']);

            $type = $data['product_type'] ?? $locked->product_type;
            if (array_key_exists('specifications', $data)) {
                $data['specifications'] = $this->filterSpecifications($type, $data['specifications'] ?? []);
            }

            if (($data['publication_status'] ?? null) === 'published') {
                $data['published_at'] = $data['published_at'] ?? $locked->published_at ?? now();
            } elseif (($data['publication_status'] ?? null) === 'draft') {
                $data['published_at'] = null;
            }

            $data['version'] = $locked->version + 1;
            $locked->update($data);

            if ($categoryIds !== null) {
                $locked->categories()->sync($categoryIds);
            }

            return $locked->refresh()->load(['brand', 'categories', 'variants']);
        });
    }

    public function updatePublication(Product $product, string $status, ?string $publishedAt = null): Product
    {
        $product->update([
            'publication_status' => $status,
            'published_at' => match ($status) {
                'published' => $product->published_at ?? now(),
                'scheduled' => $publishedAt,
                default => null,
            },
            'version' => $product->version + 1,
        ]);

        return $product->refresh();
    }

    public function archiveProduct(Product $product): void
    {
        $product->delete();
    }

    public function restoreProduct(int $productId): Product
    {
        $product = Product::withTrashed()->findOrFail($productId);
        $product->restore();

        return $product;
    }

    public function duplicateProduct(Product $source): Product
    {
        return DB::transaction(function () use ($source) {
            $source->load(['categories', 'variants', 'images']);

            $suffix = '-copy-'.Str::lower(Str::random(6));

            $copy = Product::create([
                'internal_code' => $this->uniqueCode($source->internal_code.$suffix, Product::class, 'internal_code'),
                'product_type' => $source->product_type,
                'brand_id' => $source->brand_id,
                'name_ar' => $source->name_ar,
                'name_en' => $source->name_en,
                'name_he' => $source->name_he,
                'slug_ar' => $this->uniqueCode($source->slug_ar.$suffix, Product::class, 'slug_ar'),
                'slug_en' => $this->uniqueCode($source->slug_en.$suffix, Product::class, 'slug_en'),
                'slug_he' => $this->uniqueCode($source->slug_he.$suffix, Product::class, 'slug_he'),
                'description_ar' => $source->description_ar,
                'description_en' => $source->description_en,
                'description_he' => $source->description_he,
                'seo_title_ar' => $source->seo_title_ar,
                'seo_title_en' => $source->seo_title_en,
                'seo_title_he' => $source->seo_title_he,
                'seo_description_ar' => $source->seo_description_ar,
                'seo_description_en' => $source->seo_description_en,
                'seo_description_he' => $source->seo_description_he,
                'specifications' => $source->specifications,
                'publication_status' => 'draft',
                'published_at' => null,
                'sort_order' => $source->sort_order ?? 0,
                'is_coming_soon' => false,
                'hide_when_sold_out' => (bool) $source->hide_when_sold_out,
                'allow_sold_out_page' => (bool) ($source->allow_sold_out_page ?? true),
                'is_new_arrival' => false,
                'new_arrival_until' => null,
                'is_best_seller' => false,
                'stock_display_mode' => $source->stock_display_mode,
                'stock_display_quantity' => $source->stock_display_quantity,
            ]);

            if ($source->categories->isNotEmpty()) {
                $copy->categories()->sync($source->categories->pluck('id')->all());
            }

            foreach ($source->variants as $variant) {
                $copy->variants()->create([
                    'sku' => $this->uniqueCode($variant->sku.$suffix, ProductVariant::class, 'sku'),
                    'label_ar' => $variant->label_ar,
                    'label_en' => $variant->label_en,
                    'label_he' => $variant->label_he,
                    'retail_price_agorot' => $variant->retail_price_agorot,
                    'wholesale_price_agorot' => $variant->wholesale_price_agorot,
                    'stock_quantity' => 0,
                    'is_active' => $variant->is_active,
                    'sort_order' => $variant->sort_order,
                    'stock_display_mode' => $variant->stock_display_mode,
                    'stock_display_quantity' => $variant->stock_display_quantity,
                ]);
            }

            foreach ($source->images as $image) {
                $copy->images()->create([
                    'media_asset_id' => $image->media_asset_id,
                    'path' => $image->path,
                    'width' => $image->width,
                    'height' => $image->height,
                    'alt_ar' => $image->alt_ar,
                    'alt_en' => $image->alt_en,
                    'alt_he' => $image->alt_he,
                    'is_primary' => $image->is_primary,
                    'sort_order' => $image->sort_order,
                ]);
            }

            return $copy->load(['brand', 'categories', 'variants', 'images']);
        });
    }

    public function createVariant(Product $product, array $data, int $defaultOrder = 0): ProductVariant
    {
        return $product->variants()->create([
            'sku' => $data['sku'],
            'label_ar' => $data['label_ar'],
            'label_en' => $data['label_en'],
            'label_he' => $data['label_he'],
            'retail_price_agorot' => Money::toAgorot($data['retail_price']),
            'wholesale_price_agorot' => Money::toAgorot($data['wholesale_price']),
            'stock_quantity' => (int) ($data['stock_quantity'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? $defaultOrder),
            'stock_display_mode' => $data['stock_display_mode'] ?? null,
            'stock_display_quantity' => $data['stock_display_quantity'] ?? null,
        ]);
    }

    public function updateVariant(ProductVariant $variant, array $data, ?User $actor = null): ProductVariant
    {
        $newRetail = Money::toAgorot($data['retail_price']);
        $newWholesale = Money::toAgorot($data['wholesale_price']);

        if ($actor !== null && ($newRetail !== $variant->retail_price_agorot || $newWholesale !== $variant->wholesale_price_agorot)) {
            $variant = $this->offers->updateVariantBasePrices(
                $actor,
                $variant,
                $newRetail,
                $newWholesale,
                (bool) ($data['deactivate_invalid_fixed_offers'] ?? false)
            );
        }

        $payload = [
            'sku' => $data['sku'],
            'label_ar' => $data['label_ar'],
            'label_en' => $data['label_en'],
            'label_he' => $data['label_he'],
            'retail_price_agorot' => $newRetail,
            'wholesale_price_agorot' => $newWholesale,
            'is_active' => (bool) ($data['is_active'] ?? $variant->is_active),
            'sort_order' => (int) ($data['sort_order'] ?? $variant->sort_order),
            'stock_display_mode' => $data['stock_display_mode'] ?? null,
            'stock_display_quantity' => $data['stock_display_quantity'] ?? null,
            'version' => $variant->version + 1,
        ];

        $variant->update($payload);

        return $variant->refresh();
    }

    public function archiveVariant(ProductVariant $variant): void
    {
        $activeCount = $variant->product()->first()?->variants()->where('is_active', true)->count() ?? 0;

        if ($variant->is_active && $activeCount <= 1) {
            throw ValidationException::withMessages([
                'variant' => __('catalog.validation.last_active_variant'),
            ]);
        }

        $variant->delete();
    }

    public function storefrontQuery(array $filters = [], ?string $collection = null, string $audience = 'retail'): Builder
    {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $locale = in_array(app()->getLocale(), ['ar', 'en', 'he'], true) ? app()->getLocale() : 'ar';
        $priceColumn = $audience === 'wholesale' ? 'wholesale_price_agorot' : 'retail_price_agorot';
        $now = now()->toDateTimeString();

        $query = Product::query()
            ->published()
            ->with(['brand', 'categories', 'activeVariants.offerAllocations.offer', 'images.mediaAsset'])
            ->whereHas('activeVariants')
            ->where(function (Builder $q) {
                $q->where('hide_when_sold_out', false)
                    ->orWhere('is_coming_soon', true)
                    ->orWhereHas('variants', fn (Builder $v) => $v->where('is_active', true)->where('stock_quantity', '>', 0));
            });

        match ($collection) {
            'perfumes' => $query->where('product_type', 'perfume'),
            'bakhoor' => $query->where('product_type', 'bakhoor'),
            'gift_boxes' => $query->where('product_type', 'gift_box'),
            'new_arrivals' => $query->newArrivalActive(),
            'coming_soon' => $query->where('is_coming_soon', true),
            'best_sellers' => $query->where('is_best_seller', true),
            'offers' => $this->applyActiveOfferFilter($query, $audience, $now),
            'home_offers' => $this->applyActiveOfferFilter($query, $audience, $now, null, true),
            'daily_offers' => $this->applyActiveOfferFilter($query, $audience, $now, 'daily_offer'),
            default => null,
        };

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $query->where(function (Builder $search) use ($q, $locale) {
                $search->whereLike("name_{$locale}", "%{$q}%")
                    ->orWhereLike("description_{$locale}", "%{$q}%")
                    ->orWhereHas('brand', fn (Builder $b) => $b->whereLike("name_{$locale}", "%{$q}%"))
                    ->orWhereHas('categories', fn (Builder $c) => $c->whereLike("name_{$locale}", "%{$q}%"));
            });
        }

        if (! empty($filters['type']) && in_array($filters['type'], Product::TYPES, true)) {
            $query->where('product_type', $filters['type']);
        }

        if (! empty($filters['perfume_gender']) && in_array($filters['perfume_gender'], Product::PERFUME_GENDERS, true)) {
            $query->where('perfume_gender', $filters['perfume_gender']);
        }

        if (! empty($filters['brand_id'])) {
            $query->where('brand_id', (int) $filters['brand_id']);
        }

        if (! empty($filters['brands']) && is_array($filters['brands'])) {
            $query->whereIn('brand_id', $filters['brands']);
        }

        if (! empty($filters['category_id'])) {
            $categoryId = (int) $filters['category_id'];
            $query->whereHas('categories', fn (Builder $c) => $c->where('categories.id', $categoryId));
        }

        if (! empty($filters['availability'])) {
            match ($filters['availability']) {
                'available' => $query->where('is_coming_soon', false)->hasAvailableStock(),
                'sold_out' => $query->where('is_coming_soon', false)->whereDoesntHave('variants', fn (Builder $v) => $v->where('is_active', true)->where('stock_quantity', '>', 0)),
                'coming_soon' => $query->where('is_coming_soon', true),
                default => null,
            };
        }

        [$effectiveSql, $effectiveBindings] = $this->effectiveVariantPriceSql($audience, $priceColumn, $now);
        $pricedGuard = $audience === 'wholesale'
            ? ' AND pv.wholesale_price_agorot IS NOT NULL AND pv.wholesale_price_agorot > 0'
            : '';
        $conditions = [];
        $bindings = [];
        if (! empty($filters['variant_label'])) {
            $conditions[] = "pv.label_{$locale} LIKE ?";
            $bindings[] = '%'.trim((string) $filters['variant_label']).'%';
        }
        foreach (['min_price' => '>=', 'max_price' => '<='] as $key => $operator) {
            if (isset($filters[$key]) && $filters[$key] !== '' && is_numeric($filters[$key])) {
                if ($audience === 'wholesale') {
                    $conditions[] = 'pv.wholesale_price_agorot IS NOT NULL AND pv.wholesale_price_agorot > 0';
                }
                $conditions[] = "({$effectiveSql}) {$operator} ?";
                $bindings = [...$bindings, ...$effectiveBindings, Money::toAgorot((string) $filters[$key])];
            }
        }
        if (($filters['availability'] ?? null) === 'available' && $conditions !== []) {
            $conditions[] = 'pv.stock_quantity > 0';
        }
        if ($conditions !== []) {
            $query->whereRaw('EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL AND pv.is_active = 1 AND '.implode(' AND ', $conditions).')', $bindings);
        }

        $sort = $filters['sort'] ?? 'order';
        if ($sort === 'newest_created') {
            return $query->latest('created_at')->latest('id');
        }
        if ($sort === 'newest') {
            return $query->latest('published_at')->latest('id');
        }
        if ($sort === 'price_asc') {
            return $query->orderByRaw(
                "(SELECT MIN({$effectiveSql}) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL AND pv.is_active = 1{$pricedGuard}) ASC",
                $effectiveBindings
            )->latest('id');
        }
        if ($sort === 'price_desc') {
            return $query->orderByRaw(
                "(SELECT MAX({$effectiveSql}) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL AND pv.is_active = 1{$pricedGuard}) DESC",
                $effectiveBindings
            )->latest('id');
        }
        if ($sort === 'discount_desc') {
            return $query->orderByRaw(
                "(SELECT MAX(pv.{$priceColumn} - ({$effectiveSql})) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL AND pv.is_active = 1{$pricedGuard}) DESC",
                $effectiveBindings
            )->latest('id');
        }

        return $query->orderBy('sort_order')->latest('id');
    }

    public function priceBracketQuery(int $thresholdAgorot, string $audience = 'retail'): Builder
    {
        $audience = $audience === 'wholesale' ? 'wholesale' : 'retail';
        $priceColumn = $audience === 'wholesale' ? 'wholesale_price_agorot' : 'retail_price_agorot';
        $now = now()->toDateTimeString();
        [$effectiveSql, $effectiveBindings] = $this->effectiveVariantPriceSql($audience, $priceColumn, $now);
        $pricedGuard = $audience === 'wholesale'
            ? ' AND pv.wholesale_price_agorot IS NOT NULL AND pv.wholesale_price_agorot > 0'
            : '';

        $stockEligibilitySql = '(pv.stock_quantity > 0 OR NOT EXISTS (SELECT 1 FROM product_variants pv2 WHERE pv2.product_id = products.id AND pv2.deleted_at IS NULL AND pv2.is_active = 1 AND pv2.stock_quantity > 0))';

        return $this->storefrontQuery([], null, $audience)
            ->whereRaw(
                "EXISTS (SELECT 1 FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL AND pv.is_active = 1{$pricedGuard} AND {$stockEligibilitySql} AND ({$effectiveSql}) < ?)",
                [...$effectiveBindings, $thresholdAgorot]
            )
            ->reorder()
            ->orderByRaw(
                "(SELECT MIN({$effectiveSql}) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL AND pv.is_active = 1{$pricedGuard} AND {$stockEligibilitySql} AND ({$effectiveSql}) < ?) ASC",
                [...$effectiveBindings, ...$effectiveBindings, $thresholdAgorot]
            )
            ->orderBy('products.id');
    }

    /**
     * Recommend available products similar to the given product without duplicates.
     *
     * @return Collection<int, Product>
     */
    public function similarProducts(Product $product, int $limit = 6): Collection
    {
        $categoryIds = $product->categories->pluck('id')->all();

        $candidates = Product::query()
            ->published()
            ->where('id', '!=', $product->id)
            ->where('is_coming_soon', false)
            ->hasAvailableStock()
            ->where(function (Builder $q) use ($product, $categoryIds) {
                $q->where('product_type', $product->product_type);
                if ($product->brand_id !== null) {
                    $q->orWhere('brand_id', $product->brand_id);
                }
                if ($categoryIds !== []) {
                    $q->orWhereHas('categories', fn (Builder $c) => $c->whereIn('categories.id', $categoryIds));
                }
            })
            ->with(['brand', 'categories', 'activeVariants.offerAllocations.offer', 'images.mediaAsset'])
            ->orderBy('sort_order')
            ->limit($limit * 3)
            ->get()
            ->unique('id');

        return $candidates
            ->sortByDesc(function (Product $candidate) use ($product, $categoryIds) {
                $score = 0;
                if ($candidate->product_type === $product->product_type) {
                    $score += 3;
                }
                if ($product->brand_id !== null && $candidate->brand_id === $product->brand_id) {
                    $score += 2;
                }
                if ($categoryIds !== [] && $candidate->categories->pluck('id')->intersect($categoryIds)->isNotEmpty()) {
                    $score += 2;
                }

                return $score;
            })
            ->take($limit)
            ->values();
    }

    /**
     * Shape a product for storefront HTML/JSON responses with strict audience price isolation.
     *
     * @return array<string, mixed>
     */
    public function presentProduct(Product $product, string $audience): array
    {
        $isDemoBox = $product->product_type === 'gift_box'
            && str_starts_with((string) $product->internal_code, 'DEMO-BOX-');
        $visibleVariants = $product->activeVariants->reject(
            fn (ProductVariant $variant) => $isDemoBox && $variant->sku === $product->internal_code.'-V2'
        );
        $variants = $visibleVariants->map(function (ProductVariant $variant) use ($product, $audience, $isDemoBox) {
            $priced = $this->pricing->priceVariant($variant, $audience);
            $stockDisplay = $variant->stockDisplay($product);

            return [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'label' => $isDemoBox ? __('catalog.box_variant') : $variant->localized('label'),
                'original_price_agorot' => $priced['original_price_agorot'],
                'original_price' => $priced['original_price'],
                'price_agorot' => $priced['final_price_agorot'],
                'price' => $priced['final_price'],
                'discount_amount_agorot' => $priced['discount_amount_agorot'],
                'discount_amount' => $priced['discount_amount'],
                'discount_percentage' => $priced['discount_percentage'],
                'has_discount' => $priced['has_discount'],
                'offer_id' => $priced['offer_id'],
                'offer_ends_at' => $priced['offer_ends_at'],
                'offer_placement' => $priced['offer_placement'],
                'offer_name' => $priced['offer_name'],
                'collection_type' => $priced['collection_type'],
                'revision' => $priced['revision'],
                'currency' => 'ILS',
                'wholesale_unavailable' => (bool) ($priced['wholesale_unavailable'] ?? false),
                'purchasable' => $variant->isPurchasable($product, $audience),
                'stock_display' => $stockDisplay,
            ];
        })->values()->all();

        return [
            'id' => $product->id,
            'internal_code' => $product->internal_code,
            'product_type' => $product->product_type,
            'name' => $product->localized('name'),
            'slug' => $product->localized('slug'),
            'description' => $product->localized('description'),
            'additional_info' => $product->localized('additional_info'),
            'brand' => $product->brand ? [
                'id' => $product->brand->id,
                'name' => $product->brand->localized('name'),
                'slug' => $product->brand->localized('slug'),
            ] : null,
            'availability' => $product->availabilityState(),
            'is_new_arrival' => $product->isNewArrivalActive(),
            'is_best_seller' => $product->is_best_seller,
            'is_original' => $product->is_original,
            'specifications' => $product->visibleSpecifications(),
            'images' => $product->images->map(fn ($img) => [
                'id' => $img->id,
                'variant_id' => $img->variant_id,
                'is_primary' => $img->is_primary,
                'alt' => $img->localized('alt') ?? $product->localized('name'),
                'width' => $img->width,
                'height' => $img->height,
                'card_url' => $img->url('card'),
                'detail_url' => $img->url('detail'),
                'gallery_url' => $img->url('gallery'),
                'srcset' => $img->srcset(),
            ])->values()->all(),
            'variants' => $variants,
        ];
    }

    private function filterSpecifications(string $productType, array $specs): array
    {
        $allowed = Product::SPECIFICATION_FIELDS[$productType] ?? [];
        $filtered = [];

        foreach ($allowed as $key) {
            if (array_key_exists($key, $specs) && trim((string) $specs[$key]) !== '') {
                $filtered[$key] = trim((string) $specs[$key]);
            }
        }

        return $filtered;
    }

    private function isDescendant(Category $category, int $targetParentId): bool
    {
        $current = Category::withTrashed()->find($targetParentId);

        while ($current !== null) {
            if ($current->id === $category->id) {
                return true;
            }
            $current = $current->parent_id ? Category::withTrashed()->find($current->parent_id) : null;
        }

        return false;
    }

    private function uniqueCode(string $base, string $modelClass, string $column): string
    {
        $candidate = mb_substr($base, 0, 60);
        $counter = 1;

        while ($modelClass::withTrashed()->where($column, $candidate)->exists()) {
            $candidate = mb_substr($base, 0, 52).'-'.$counter++;
        }

        return $candidate;
    }

    private function applyActiveOfferFilter(Builder $query, string $audience, string $now, ?string $collectionType = null, bool $home = false): void
    {
        $query->whereHas('activeVariants.offerAllocations', function (Builder $alloc) use ($audience, $now, $collectionType, $home) {
            $alloc->where('audience', $audience)
                ->where('is_active', true)
                ->whereHas('offer', function (Builder $offer) use ($audience, $now, $collectionType, $home) {
                    $offer->whereNull('deleted_at')
                        ->where('status', 'active')
                        ->where("{$audience}_enabled", true)
                        ->where("{$audience}_active", true)
                        ->where(fn (Builder $s) => $s->whereNull("{$audience}_starts_at")->orWhere("{$audience}_starts_at", '<=', $now))
                        ->where(fn (Builder $e) => $e->whereNull("{$audience}_ends_at")->orWhere("{$audience}_ends_at", '>', $now));

                    if ($home) {
                        $offer->where('placement', 'home_and_offers');
                    }
                    $priceColumn = $audience === 'wholesale' ? 'wholesale_price_agorot' : 'retail_price_agorot';
                    $offer->where(function (Builder $discount) use ($audience, $priceColumn) {
                        $discount->where(fn (Builder $percentage) => $percentage->where("{$audience}_method", 'percentage')->where("{$audience}_value", '>', 0))
                            ->orWhere(fn (Builder $fixed) => $fixed->where("{$audience}_method", 'fixed_price')->whereColumn("offers.{$audience}_value", '<', "product_variants.{$priceColumn}"));
                    });

                    if ($collectionType !== null) {
                        $offer->where('collection_type', $collectionType);
                    }
                });
        });
    }

    /**
     * @return array{string, array<int, string>}
     */
    private function effectiveVariantPriceSql(string $audience, string $priceColumn, string $now): array
    {
        $sql = "COALESCE((
            SELECT CASE
                WHEN o.{$audience}_method = 'percentage'
                    THEN pv.{$priceColumn} - ROUND((pv.{$priceColumn} * o.{$audience}_value) / 10000.0, 0)
                WHEN o.{$audience}_method = 'fixed_price' AND o.{$audience}_value <= pv.{$priceColumn}
                    THEN o.{$audience}_value
                ELSE pv.{$priceColumn}
            END
            FROM offer_variant_allocations ova
            INNER JOIN offers o ON o.id = ova.offer_id
            WHERE ova.variant_id = pv.id
              AND ova.audience = ?
              AND ova.is_active = 1
              AND o.deleted_at IS NULL
              AND o.status = 'active'
              AND o.{$audience}_enabled = 1
              AND o.{$audience}_active = 1
              AND (o.{$audience}_starts_at IS NULL OR o.{$audience}_starts_at <= ?)
              AND (o.{$audience}_ends_at IS NULL OR o.{$audience}_ends_at > ?)
            LIMIT 1
        ), pv.{$priceColumn})";

        return [$sql, [$audience, $now, $now]];
    }
}
