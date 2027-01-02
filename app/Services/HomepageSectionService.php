<?php

namespace App\Services;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class HomepageSectionService
{
    public function __construct(private CatalogService $catalog, private MediaService $media) {}

    public static function normalize(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/[\s\p{Z}]+/u', ' ', $name) ?? $name));
    }

    public function save(User $actor, ?HomepageSection $section, array $data, array $files = []): HomepageSection
    {
        Gate::forUser($actor)->authorize('settings.manage_banners');
        $newMedia = [];
        try {
            $removeImages = $data['remove_images'] ?? [];
            unset($data['remove_images']);
            foreach (HomepageSection::DEVICES as $device) {
                if (! empty($removeImages[$device]) && ! isset($files[$device])) {
                    $data["{$device}_media_id"] = null;
                }
                if (isset($files[$device])) {
                    $asset = $this->media->storeImage($files[$device], 'homepage-sections', [
                        'card' => 720, 'detail' => 1440, 'gallery' => 2172,
                    ], $actor);
                    $newMedia[] = $asset;
                    $data["{$device}_media_id"] = $asset->id;
                }
            }

            return DB::transaction(function () use ($actor, $section, $data) {
                $locked = $section ? HomepageSection::whereKey($section->id)->lockForUpdate()->firstOrFail() : new HomepageSection;
                if ($locked->exists && $locked->system_key) {
                    foreach (['source', 'product_type'] as $key) {
                        if (array_key_exists($key, $data) && $data[$key] !== $locked->$key) {
                            throw ValidationException::withMessages([$key => __('cu04.core_protected')]);
                        }
                    }
                    foreach (['source', 'product_type', 'filters'] as $key) {
                        unset($data[$key]);
                    }
                }
                $ids = $data['product_ids'] ?? null;
                unset($data['product_ids']);
                if (isset($data['filters']['category_ids'])) {
                    $data['filters']['category_ids'] = array_values(array_unique(array_map('intval', $data['filters']['category_ids'])));
                }
                $locked->fill($data)->save();
                if ($locked->source === 'automatic' && ! $locked->system_key) {
                    $locked->products()->detach();
                }
                foreach (['name_ar', 'name_en', 'name_he'] as $key) {
                    $name = self::normalize($locked->$key);
                    $owner = DB::table('homepage_section_names')->where('normalized', $name)->value('section_id');
                    if ($owner !== null && (int) $owner !== $locked->id) {
                        throw ValidationException::withMessages([$key => __('cu04.duplicate_name')]);
                    }
                    DB::table('homepage_section_names')->insertOrIgnore(['section_id' => $locked->id, 'normalized' => $name]);
                    if ((int) DB::table('homepage_section_names')->where('normalized', $name)->value('section_id') !== $locked->id) {
                        throw ValidationException::withMessages([$key => __('cu04.duplicate_name')]);
                    }
                }
                if ($ids !== null) {
                    $this->syncManual($locked, $ids);
                }
                DB::table('home_curation_audits')->insert([
                    'actor_id' => $actor->id, 'section' => 'homepage_sections',
                    'action' => 'section.saved', 'payload' => json_encode(['section_id' => $locked->id]),
                    'created_at' => now(),
                ]);

                return $locked->refresh();
            });
        } catch (\Throwable $e) {
            foreach ($newMedia as $asset) {
                $this->media->deleteAssetIfUnreferenced($asset);
            }
            throw $e;
        }
    }

    public function syncManual(HomepageSection $section, array $ids): void
    {
        if (! in_array($section->source, ['manual', 'mixed'], true) || $section->system_key) {
            throw ValidationException::withMessages(['product_ids' => __('cu04.manual_forbidden')]);
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (Product::whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['product_ids' => __('cu04.invalid_product')]);
        }
        $section->products()->sync(collect($ids)->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
    }

    public function productMemberships(Product $product, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $allowed = HomepageSection::whereIn('id', $ids)->whereNull('system_key')->whereIn('source', ['manual', 'mixed'])->pluck('id');
        if ($allowed->count() !== count($ids)) {
            throw ValidationException::withMessages(['home_section_ids' => __('cu04.manual_forbidden')]);
        }
        $existing = DB::table('homepage_section_product')->where('product_id', $product->id)->pluck('section_id')->all();
        DB::table('homepage_section_product')->where('product_id', $product->id)->whereNotIn('section_id', $ids)->delete();
        foreach ($ids as $id) {
            if (in_array($id, $existing)) {
                continue;
            }
            $next = (int) DB::table('homepage_section_product')->where('section_id', $id)->max('sort_order') + 1;
            DB::table('homepage_section_product')->insertOrIgnore(['section_id' => $id, 'product_id' => $product->id, 'sort_order' => $next]);
        }
        if (array_diff($existing, $ids) || array_diff($ids, $existing)) {
            DB::table('home_curation_audits')->insert([
                'actor_id' => auth()->id(), 'section' => 'homepage_sections', 'action' => 'product.membership',
                'payload' => json_encode(['product_id' => $product->id, 'before' => $existing, 'after' => $ids]), 'created_at' => now(),
            ]);
        }
    }

    public function resolveNames(string $raw): array
    {
        $ids = [];
        foreach (explode('|', $raw) as $name) {
            $name = self::normalize($name);
            if ($name === '') {
                continue;
            }
            $id = DB::table('homepage_section_names')->where('normalized', $name)->value('section_id');
            if ($id === null) {
                throw ValidationException::withMessages(['home_sections' => __('cu04.unknown_section', ['name' => $name])]);
            }
            $section = HomepageSection::findOrFail($id);
            if ($section->system_key || ! in_array($section->source, ['manual', 'mixed'], true)) {
                throw ValidationException::withMessages(['home_sections' => __('cu04.manual_forbidden')]);
            }
            $ids[] = (int) $id;
        }

        return array_values(array_unique($ids));
    }

    public function products(HomepageSection $section, string $audience): Collection
    {
        $limit = max(1, min(48, $section->product_limit));
        $base = fn () => $this->catalog->storefrontQuery([], null, $audience)->setEagerLoads([])->reorder();
        $manual = collect();
        if (in_array($section->source, ['manual', 'mixed'], true)) {
            $manual = $base()->join('homepage_section_product as hp', 'hp.product_id', '=', 'products.id')
                ->where('hp.section_id', $section->id)->select('products.*')
                ->orderBy('hp.sort_order')->orderBy('products.id')->limit($limit)->get();
        }
        if (! in_array($section->source, ['automatic', 'mixed'], true) || $manual->count() >= $limit) {
            return $manual;
        }
        $sort = in_array($section->product_sort, ['newest', 'price_asc', 'price_desc'], true) ? $section->product_sort : 'order';
        $query = $this->catalog->storefrontQuery(['sort' => $sort], null, $audience)
            ->setEagerLoads([])->whereNotIn('products.id', $manual->pluck('id'));
        if ($section->product_type) {
            $query->where('products.product_type', $section->product_type);
        }
        $filters = $section->filters ?? [];
        if (! empty($filters['category_ids'])) {
            $this->applyCategoryFilters($query, $filters['category_ids']);
        }
        if (! empty($filters['brand_ids'])) {
            $query->whereIn('products.brand_id', $filters['brand_ids']);
        }
        if (isset($filters['min_price']) || isset($filters['max_price'])) {
            $query = $this->catalog->storefrontQuery(array_intersect_key($filters, array_flip(['min_price', 'max_price'])) + ['sort' => $sort, 'availability' => 'available'], null, $audience)
                ->setEagerLoads([])->whereNotIn('products.id', $manual->pluck('id'));
            if ($section->product_type) {
                $query->where('products.product_type', $section->product_type);
            }
            if (! empty($filters['category_ids'])) {
                $this->applyCategoryFilters($query, $filters['category_ids']);
            }
            if (! empty($filters['brand_ids'])) {
                $query->whereIn('products.brand_id', $filters['brand_ids']);
            }
        }
        if ($section->product_sort === 'bestselling') {
            $query->reorder()->orderByRaw("(SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = products.id AND oi.line_type = 'standard' AND o.status = 'delivered' AND o.payment_status = 'paid') DESC")
                ->orderBy('products.id');
        }

        return $manual->concat($query->limit($limit - $manual->count())->get())->values();
    }

    private function applyCategoryFilters(Builder $query, array $ids): void
    {
        $categories = Category::query()->get(['id', 'parent_id'])->keyBy('id');
        $groups = [];
        foreach ($ids as $id) {
            $category = $categories->get($id);
            if (! $category) {
                continue;
            }
            $root = $category;
            $visited = [];
            while ($root->parent_id && isset($categories[$root->parent_id]) && ! isset($visited[$root->id])) {
                $visited[$root->id] = true;
                $root = $categories[$root->parent_id];
            }
            $matches = [(int) $id];
            for ($i = 0; $i < count($matches); $i++) {
                foreach ($categories as $child) {
                    if ((int) $child->parent_id === $matches[$i] && ! in_array($child->id, $matches, true)) {
                        $matches[] = $child->id;
                    }
                }
            }
            $groups[$root->id] = array_unique(array_merge($groups[$root->id] ?? [], $matches));
        }
        foreach ($groups as $matches) {
            $query->whereHas('categories', fn (Builder $q) => $q->whereIn('categories.id', $matches));
        }
    }
}
