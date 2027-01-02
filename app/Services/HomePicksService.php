<?php

namespace App\Services;

use App\Models\HomeCuratedItem;
use App\Models\HomeCurationAudit;
use App\Models\HomeSectionConfig;
use App\Models\Product;
use App\Models\User;
use App\Support\PublicCatalogCache;
use App\Support\RequestSchema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class HomePicksService
{
    public const SECTION_KEY = 'bw_picks';

    public function __construct(private CatalogService $catalog) {}

    public function sectionConfig(): HomeSectionConfig
    {
        $cached = PublicCatalogCache::homeSectionConfigs()->get(self::SECTION_KEY);
        if ($cached !== null) {
            return $cached;
        }

        return HomeSectionConfig::firstOrCreate(
            ['key' => self::SECTION_KEY],
            ['is_enabled' => true, 'version' => 1]
        );
    }

    /**
     * @return array{products: Collection<int, Product>, has_more: bool, version: int}
     */
    public function storefrontProductModels(string $audience, int $limit = 12, int $offset = 0, bool $eagerLoad = true): array
    {
        if (! RequestSchema::hasTable('home_curated_items') || ! RequestSchema::hasTable('home_section_configs')) {
            return ['products' => collect(), 'has_more' => false, 'version' => 1];
        }

        $config = $this->sectionConfig();
        if (! $config->is_enabled) {
            return ['products' => collect(), 'has_more' => false, 'version' => $config->version];
        }

        $limit = max(1, min(48, $limit));
        $offset = max(0, $offset);

        $query = $this->catalog->storefrontQuery([], null, $audience);
        if (! $eagerLoad) {
            $query->setEagerLoads([]);
        }

        $rows = $query
            ->join('home_curated_items as hci', function ($join) {
                $join->on('hci.product_id', '=', 'products.id')
                    ->where('hci.section_key', '=', self::SECTION_KEY);
            })
            ->select('products.*')
            ->reorder()
            ->orderBy('hci.sort_order')
            ->orderBy('products.id')
            ->offset($offset)
            ->limit($limit + 1)
            ->get();

        return [
            'products' => $rows->take($limit)->values(),
            'has_more' => $rows->count() > $limit,
            'version' => $config->version,
        ];
    }

    /**
     * @return array{items: Collection<int, array<string, mixed>>, has_more: bool, version: int}
     */
    public function storefrontItems(string $audience, int $limit = 12, int $offset = 0): array
    {
        $raw = $this->storefrontProductModels($audience, $limit, $offset, true);

        return [
            'items' => $raw['products']->map(fn (Product $product) => $this->catalog->presentProduct($product, $audience)),
            'has_more' => $raw['has_more'],
            'version' => $raw['version'],
        ];
    }

    public function adminList(array $filters = []): LengthAwarePaginator
    {
        $query = HomeCuratedItem::query()
            ->where('section_key', self::SECTION_KEY)
            ->with(['product' => fn ($q) => $q->withTrashed()->with(['brand', 'images', 'activeVariants'])])
            ->orderBy('sort_order')
            ->orderBy('id');

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $query->whereHas('product', function ($p) use ($q) {
                $p->withTrashed()->where(function ($sub) use ($q) {
                    $sub->whereLike('name_ar', "%{$q}%")
                        ->orWhereLike('name_en', "%{$q}%")
                        ->orWhereLike('name_he', "%{$q}%")
                        ->orWhereLike('internal_code', "%{$q}%");
                });
            });
        }

        if (! empty($filters['type'])) {
            $type = $filters['type'];
            $query->whereHas('product', fn ($p) => $p->withTrashed()->where('product_type', $type));
        }

        if (! empty($filters['status'])) {
            $status = $filters['status'];
            $query->whereHas('product', function ($p) use ($status) {
                if ($status === 'eligible') {
                    $p->published()->whereHas('activeVariants')->where(function ($v) {
                        $v->where('hide_when_sold_out', false)
                            ->orWhere('is_coming_soon', true)
                            ->orWhereHas('variants', fn ($pv) => $pv->where('is_active', true)->where('stock_quantity', '>', 0));
                    });
                } elseif ($status === 'hidden') {
                    $p->withTrashed()->where(function ($h) {
                        $h->whereNotNull('deleted_at')
                            ->orWhere('publication_status', '!=', 'published')
                            ->orWhereDoesntHave('activeVariants')
                            ->orWhere(fn ($so) => $so->where('hide_when_sold_out', true)
                                ->where('is_coming_soon', false)
                                ->whereDoesntHave('variants', fn ($pv) => $pv->where('is_active', true)->where('stock_quantity', '>', 0)));
                    });
                }
            });
        }

        $paginator = $query->paginate(15)->withQueryString();
        $paginator->getCollection()->transform(function (HomeCuratedItem $item) {
            $product = $item->product;
            $eligible = $product && $product->isPublishedNow() && $product->activeVariants->isNotEmpty()
                && (! $product->hide_when_sold_out || $product->is_coming_soon || $product->activeVariants->contains(fn ($v) => $v->stock_quantity > 0));
            $item->setAttribute('is_eligible', $eligible);
            $reason = null;
            if (! $eligible) {
                if (! $product || $product->trashed()) {
                    $reason = 'archived';
                } elseif ($product->publication_status !== 'published') {
                    $reason = 'draft';
                } elseif ($product->activeVariants->isEmpty() || ($product->hide_when_sold_out && ! $product->is_coming_soon)) {
                    $reason = 'out_of_stock';
                } else {
                    $reason = 'ineligible';
                }
            }
            $item->setAttribute('hidden_reason_key', $reason);

            return $item;
        });

        return $paginator;
    }

    /**
     * @return array{total: int, visible: int, hidden: int}
     */
    public function summary(): array
    {
        $total = HomeCuratedItem::query()->where('section_key', self::SECTION_KEY)->count();
        $visible = HomeCuratedItem::query()
            ->where('section_key', self::SECTION_KEY)
            ->whereHas('product', function ($p) {
                $p->published()->whereHas('activeVariants')->where(function ($v) {
                    $v->where('hide_when_sold_out', false)
                        ->orWhere('is_coming_soon', true)
                        ->orWhereHas('variants', fn ($pv) => $pv->where('is_active', true)->where('stock_quantity', '>', 0));
                });
            })
            ->count();

        return [
            'total' => $total,
            'visible' => $visible,
            'hidden' => max(0, $total - $visible),
        ];
    }

    public function addProduct(User $actor, int $productId): HomeCuratedItem
    {
        Gate::forUser($actor)->authorize('settings.manage_home_picks');

        return DB::transaction(function () use ($actor, $productId) {
            $config = $this->lockConfig();
            $product = Product::query()->whereKey($productId)->firstOrFail();

            if (! in_array($product->product_type, Product::TYPES, true)) {
                throw ValidationException::withMessages(['product_id' => __('f08.picks.invalid_type')]);
            }

            $existing = HomeCuratedItem::query()
                ->where('section_key', self::SECTION_KEY)
                ->where('product_id', $product->id)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $nextOrder = ((int) HomeCuratedItem::query()->where('section_key', self::SECTION_KEY)->max('sort_order')) + 1;

            $item = HomeCuratedItem::create([
                'section_key' => self::SECTION_KEY,
                'product_id' => $product->id,
                'sort_order' => $nextOrder,
                'added_by' => $actor->id,
            ]);

            $this->bumpVersion($config, $actor);
            $this->audit($actor, 'picks.added', ['product_ids' => [$product->id], 'sort_order' => $nextOrder]);

            return $item;
        });
    }

    public function addProducts(User $actor, array $productIds): int
    {
        Gate::forUser($actor)->authorize('settings.manage_home_picks');

        $ids = array_values(array_unique(array_map('intval', $productIds)));
        if ($ids === []) {
            throw ValidationException::withMessages(['product_ids' => __('f08.picks.select_at_least_one')]);
        }

        return DB::transaction(function () use ($actor, $ids) {
            $config = $this->lockConfig();
            $products = Product::query()->whereIn('id', $ids)->whereIn('product_type', Product::TYPES)->pluck('id')->all();
            if (count($products) !== count($ids)) {
                throw ValidationException::withMessages(['product_ids' => __('f08.picks.invalid_selection')]);
            }

            $existingIds = HomeCuratedItem::query()
                ->where('section_key', self::SECTION_KEY)
                ->whereIn('product_id', $ids)
                ->pluck('product_id')
                ->all();

            $toAdd = array_values(array_diff($ids, $existingIds));
            if ($toAdd === []) {
                return 0;
            }

            $nextOrder = ((int) HomeCuratedItem::query()->where('section_key', self::SECTION_KEY)->max('sort_order')) + 1;
            foreach ($toAdd as $productId) {
                HomeCuratedItem::create([
                    'section_key' => self::SECTION_KEY,
                    'product_id' => $productId,
                    'sort_order' => $nextOrder++,
                    'added_by' => $actor->id,
                ]);
            }

            $this->bumpVersion($config, $actor);
            $this->audit($actor, 'picks.batch_added', ['product_ids' => $toAdd]);

            return count($toAdd);
        });
    }

    public function setProductMembership(User $actor, Product $product, bool $selected): bool
    {
        Gate::forUser($actor)->authorize('settings.manage_home_picks');

        if ($selected) {
            $this->addProduct($actor, $product->id);

            return true;
        }

        $this->removeProduct($actor, $product->id);

        return false;
    }

    public function removeProduct(User $actor, int $productId): bool
    {
        Gate::forUser($actor)->authorize('settings.manage_home_picks');

        return DB::transaction(function () use ($actor, $productId) {
            $config = $this->lockConfig();
            $deleted = HomeCuratedItem::query()
                ->where('section_key', self::SECTION_KEY)
                ->where('product_id', $productId)
                ->delete();

            if ($deleted > 0) {
                $this->bumpVersion($config, $actor);
                $this->audit($actor, 'picks.removed', ['product_ids' => [$productId]]);
            }

            return $deleted > 0;
        });
    }

    public function bulkRemove(User $actor, array $productIds): int
    {
        Gate::forUser($actor)->authorize('settings.manage_home_picks');

        $ids = array_values(array_unique(array_map('intval', $productIds)));
        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($actor, $ids) {
            $config = $this->lockConfig();
            $deleted = HomeCuratedItem::query()
                ->where('section_key', self::SECTION_KEY)
                ->whereIn('product_id', $ids)
                ->delete();

            if ($deleted > 0) {
                $this->bumpVersion($config, $actor);
                $this->audit($actor, 'picks.bulk_removed', ['product_ids' => $ids, 'count' => $deleted]);
            }

            return $deleted;
        });
    }

    public function reorder(User $actor, array $orderedProductIds, int $expectedVersion): int
    {
        Gate::forUser($actor)->authorize('settings.manage_home_picks');

        $orderedIds = array_values(array_map('intval', $orderedProductIds));
        if (count($orderedIds) !== count(array_unique($orderedIds))) {
            throw ValidationException::withMessages(['order' => __('f08.picks.duplicate_order')]);
        }

        return DB::transaction(function () use ($actor, $orderedIds, $expectedVersion) {
            $config = $this->lockConfig();
            if ($config->version !== $expectedVersion) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $items = HomeCuratedItem::query()
                ->where('section_key', self::SECTION_KEY)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->keyBy('product_id');

            $currentIds = $items->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
            $submittedSorted = collect($orderedIds)->sort()->values()->all();
            if ($currentIds !== $submittedSorted) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $before = $items->keys()->values()->all();
            foreach ($orderedIds as $index => $productId) {
                $item = $items->get($productId);
                $targetOrder = $index + 1;
                if ($item && $item->sort_order !== $targetOrder) {
                    $item->update(['sort_order' => $targetOrder]);
                }
            }

            $newVersion = $this->bumpVersion($config, $actor);
            $this->audit($actor, 'picks.reordered', ['before' => $before, 'after' => $orderedIds]);

            return $newVersion;
        });
    }

    public function move(User $actor, int $productId, string $direction, int $expectedVersion): int
    {
        Gate::forUser($actor)->authorize('settings.manage_home_picks');

        if (! in_array($direction, ['up', 'down', 'top', 'bottom'], true)) {
            throw ValidationException::withMessages(['direction' => __('ui.common.error')]);
        }

        return DB::transaction(function () use ($actor, $productId, $direction, $expectedVersion) {
            $config = $this->lockConfig();
            if ($config->version !== $expectedVersion) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $items = HomeCuratedItem::query()
                ->where('section_key', self::SECTION_KEY)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $ids = $items->pluck('product_id')->map(fn ($id) => (int) $id)->values()->all();
            $pos = array_search($productId, $ids, true);
            if ($pos === false) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $before = $ids;
            $targetPos = match ($direction) {
                'up' => max(0, $pos - 1),
                'down' => min(count($ids) - 1, $pos + 1),
                'top' => 0,
                'bottom' => count($ids) - 1,
            };

            if ($targetPos !== $pos) {
                array_splice($ids, $pos, 1);
                array_splice($ids, $targetPos, 0, [$productId]);
                $byProduct = $items->keyBy('product_id');
                foreach ($ids as $index => $pid) {
                    $item = $byProduct->get($pid);
                    $targetOrder = $index + 1;
                    if ($item && $item->sort_order !== $targetOrder) {
                        $item->update(['sort_order' => $targetOrder]);
                    }
                }
            }

            $newVersion = $this->bumpVersion($config, $actor);
            $this->audit($actor, 'picks.moved', ['product_id' => $productId, 'direction' => $direction, 'before' => $before, 'after' => $ids]);

            return $newVersion;
        });
    }

    public function pickerProducts(array $filters = []): LengthAwarePaginator
    {
        $selectedIds = HomeCuratedItem::query()->where('section_key', self::SECTION_KEY)->pluck('product_id')->all();

        $query = Product::query()
            ->with(['brand', 'images', 'activeVariants'])
            ->whereIn('product_type', Product::TYPES)
            ->orderByDesc('id');

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->whereLike('name_ar', "%{$q}%")
                    ->orWhereLike('name_en', "%{$q}%")
                    ->orWhereLike('name_he', "%{$q}%")
                    ->orWhereLike('internal_code', "%{$q}%")
                    ->orWhereHas('variants', fn ($v) => $v->whereLike('sku', "%{$q}%"))
                    ->orWhereHas('brand', fn ($b) => $b->whereLike('name_ar', "%{$q}%")->orWhereLike('name_en', "%{$q}%")->orWhereLike('name_he', "%{$q}%"));
            });
        }

        if (! empty($filters['type']) && in_array($filters['type'], Product::TYPES, true)) {
            $query->where('product_type', $filters['type']);
        }

        if (! empty($filters['brand_id'])) {
            $query->where('brand_id', (int) $filters['brand_id']);
        }

        if (! empty($filters['status']) && in_array($filters['status'], Product::PUBLICATION_STATUSES, true)) {
            $query->where('publication_status', $filters['status']);
        }

        $paginator = $query->paginate(15)->withQueryString();
        $paginator->getCollection()->transform(function (Product $product) use ($selectedIds) {
            $product->setAttribute('is_picked', in_array($product->id, $selectedIds, true));

            return $product;
        });

        return $paginator;
    }

    private function lockConfig(): HomeSectionConfig
    {
        $config = HomeSectionConfig::query()->whereKey(self::SECTION_KEY)->lockForUpdate()->first();
        if ($config === null) {
            $config = HomeSectionConfig::create(['key' => self::SECTION_KEY, 'is_enabled' => true, 'version' => 1]);
            $config = HomeSectionConfig::query()->whereKey(self::SECTION_KEY)->lockForUpdate()->firstOrFail();
        }

        return $config;
    }

    private function bumpVersion(HomeSectionConfig $config, User $actor): int
    {
        $next = $config->version + 1;
        $config->update(['version' => $next, 'updated_by' => $actor->id]);

        return $next;
    }

    private function audit(User $actor, string $action, array $payload): void
    {
        HomeCurationAudit::create([
            'actor_id' => $actor->id,
            'section' => self::SECTION_KEY,
            'action' => $action,
            'payload' => $payload,
        ]);
    }
}
