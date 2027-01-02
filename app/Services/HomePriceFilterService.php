<?php

namespace App\Services;

use App\Models\HomeCurationAudit;
use App\Models\HomePriceFilter;
use App\Models\HomeSectionConfig;
use App\Models\User;
use App\Support\PublicCatalogCache;
use App\Support\RequestSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class HomePriceFilterService
{
    public const SECTION_KEY = 'shop_by_price';

    public const HIDE_EMPTY_KEY = 'shop_by_price_hide_empty';

    public const MAX_FILTERS = PHP_INT_MAX;

    public const DEFAULT_THRESHOLDS = [15000, 25000, 35000];

    public function __construct(private CatalogService $catalog) {}

    public function ensureDefaults(): HomeSectionConfig
    {
        $existing = PublicCatalogCache::homeSectionConfigs()->get(self::SECTION_KEY);
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () {
            $config = HomeSectionConfig::query()->whereKey(self::SECTION_KEY)->lockForUpdate()->first();
            if ($config !== null) {
                return $config;
            }

            $config = HomeSectionConfig::create([
                'key' => self::SECTION_KEY,
                'is_enabled' => true,
                'version' => 1,
            ]);

            if (HomePriceFilter::query()->where('market', 'PS')->doesntExist()) {
                foreach (self::DEFAULT_THRESHOLDS as $index => $threshold) {
                    HomePriceFilter::create([
                        'market' => 'PS',
                        'threshold_agorot' => $threshold,
                        'is_active' => true,
                        'sort_order' => $index + 1,
                    ]);
                }
            }

            return $config;
        });
    }

    public function activeFilters(string $market = 'PS'): Collection
    {
        if (! RequestSchema::hasTable('home_price_filters') || ! RequestSchema::hasTable('home_section_configs')) {
            return collect();
        }

        $config = $this->ensureDefaults();
        if (! $config->is_enabled) {
            return collect();
        }

        return PublicCatalogCache::activeHomePriceFilters($market);
    }

    public function allFilters(string $market = 'PS'): Collection
    {
        $this->ensureDefaults();

        return HomePriceFilter::query()
            ->where('market', $market)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function defaultActiveFilter(Collection $activeFilters): ?HomePriceFilter
    {
        if ($activeFilters->isEmpty()) {
            return null;
        }

        return $activeFilters->firstWhere('threshold_agorot', 15000) ?? $activeFilters->first();
    }

    public function hasAnyQualifyingProduct(Collection $activeFilters, string $audience): bool
    {
        if ($activeFilters->isEmpty()) {
            return false;
        }

        foreach ($activeFilters as $filter) {
            if ($this->catalog->priceBracketQuery($filter->threshold_agorot, $audience, $filter->minimum_agorot ?? 0)->setEagerLoads([])->reorder()->exists()) {
                return true;
            }
        }

        return false;
    }

    public function hideWhenEmpty(): bool
    {
        if (! RequestSchema::hasTable('home_section_configs')) {
            return false;
        }

        return (bool) (PublicCatalogCache::homeSectionConfigs()->get(self::HIDE_EMPTY_KEY)?->is_enabled ?? false);
    }

    public function setSectionEnabled(User $actor, bool $enabled, int $expectedVersion, ?bool $hideWhenEmpty = null): HomeSectionConfig
    {
        Gate::forUser($actor)->authorize('settings.manage_price_filters');

        return DB::transaction(function () use ($actor, $enabled, $expectedVersion, $hideWhenEmpty) {
            $config = $this->lockConfig();
            if ($config->version !== $expectedVersion) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $before = $config->is_enabled;
            $config->update([
                'is_enabled' => $enabled,
                'version' => $config->version + 1,
                'updated_by' => $actor->id,
            ]);

            if ($hideWhenEmpty !== null) {
                $emptyConfig = HomeSectionConfig::query()->firstOrCreate(
                    ['key' => self::HIDE_EMPTY_KEY],
                    ['is_enabled' => false, 'version' => 1]
                );
                $emptyConfig->update([
                    'is_enabled' => $hideWhenEmpty,
                    'version' => $emptyConfig->version + 1,
                    'updated_by' => $actor->id,
                ]);
            }

            $this->audit($actor, 'price_section.toggled', ['before' => $before, 'after' => $enabled, 'hide_when_empty' => $hideWhenEmpty]);

            return $config->refresh();
        });
    }

    public function createFilter(User $actor, array $data, int $expectedVersion): HomePriceFilter
    {
        Gate::forUser($actor)->authorize('settings.manage_price_filters');

        return DB::transaction(function () use ($actor, $data, $expectedVersion) {
            $config = $this->lockConfig();
            if ($config->version !== $expectedVersion) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $market = 'PS';
            if (HomePriceFilter::query()->where('market', $market)->count() >= self::MAX_FILTERS) {
                throw ValidationException::withMessages(['threshold' => __('f08.price.max_filters')]);
            }

            $thresholdAgorot = (int) $data['threshold_agorot'];
            $minimum = (int) ($data['minimum_agorot'] ?? 0);
            if ($thresholdAgorot <= $minimum || $minimum < 0) {
                throw ValidationException::withMessages(['threshold' => __('f08.price.positive_threshold')]);
            }

            if (HomePriceFilter::query()->where('market', $market)->where('threshold_agorot', $thresholdAgorot)->where('minimum_agorot', $minimum)->exists()) {
                throw ValidationException::withMessages(['threshold' => __('f08.price.duplicate_threshold')]);
            }

            $nextOrder = ((int) HomePriceFilter::query()->where('market', $market)->max('sort_order')) + 1;
            $filter = HomePriceFilter::create([
                'market' => $market,
                'threshold_agorot' => $thresholdAgorot,
                'minimum_agorot' => $minimum,
                'label_ar' => $this->cleanLabel($data['label_ar'] ?? null),
                'label_en' => $this->cleanLabel($data['label_en'] ?? null),
                'label_he' => $this->cleanLabel($data['label_he'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'sort_order' => $nextOrder,
                'updated_by' => $actor->id,
            ]);

            $this->bumpVersion($config, $actor);
            $this->audit($actor, 'price_filter.created', ['id' => $filter->id, 'threshold_agorot' => $thresholdAgorot]);

            return $filter;
        });
    }

    public function updateFilter(User $actor, HomePriceFilter $filter, array $data, int $expectedVersion): HomePriceFilter
    {
        Gate::forUser($actor)->authorize('settings.manage_price_filters');

        return DB::transaction(function () use ($actor, $filter, $data, $expectedVersion) {
            $config = $this->lockConfig();
            if ($config->version !== $expectedVersion) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $locked = HomePriceFilter::query()->whereKey($filter->id)->lockForUpdate()->firstOrFail();
            $thresholdAgorot = (int) $data['threshold_agorot'];
            $minimum = (int) ($data['minimum_agorot'] ?? $locked->minimum_agorot ?? 0);
            if ($thresholdAgorot <= $minimum || $minimum < 0) {
                throw ValidationException::withMessages(['threshold' => __('f08.price.positive_threshold')]);
            }

            $duplicate = HomePriceFilter::query()
                ->where('market', $locked->market)
                ->where('threshold_agorot', $thresholdAgorot)
                ->where('minimum_agorot', $minimum)
                ->whereKeyNot($locked->id)
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['threshold' => __('f08.price.duplicate_threshold')]);
            }

            $before = [
                'threshold_agorot' => $locked->threshold_agorot,
                'is_active' => $locked->is_active,
            ];

            $locked->update([
                'threshold_agorot' => $thresholdAgorot,
                'minimum_agorot' => $minimum,
                'label_ar' => $this->cleanLabel($data['label_ar'] ?? null),
                'label_en' => $this->cleanLabel($data['label_en'] ?? null),
                'label_he' => $this->cleanLabel($data['label_he'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? $locked->is_active),
                'updated_by' => $actor->id,
            ]);

            $this->bumpVersion($config, $actor);
            $this->audit($actor, 'price_filter.updated', ['id' => $locked->id, 'before' => $before, 'after' => ['threshold_agorot' => $thresholdAgorot, 'is_active' => $locked->is_active]]);

            return $locked->refresh();
        });
    }

    public function deleteFilter(User $actor, HomePriceFilter $filter, int $expectedVersion): void
    {
        Gate::forUser($actor)->authorize('settings.manage_price_filters');

        DB::transaction(function () use ($actor, $filter, $expectedVersion) {
            $config = $this->lockConfig();
            if ($config->version !== $expectedVersion) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $locked = HomePriceFilter::query()->whereKey($filter->id)->lockForUpdate()->firstOrFail();
            $id = $locked->id;
            $threshold = $locked->threshold_agorot;
            $locked->delete();

            $this->bumpVersion($config, $actor);
            $this->audit($actor, 'price_filter.deleted', ['id' => $id, 'threshold_agorot' => $threshold]);
        });
    }

    public function reorderFilters(User $actor, array $orderedIds, int $expectedVersion): int
    {
        Gate::forUser($actor)->authorize('settings.manage_price_filters');

        $orderedIds = array_values(array_map('intval', $orderedIds));
        if (count($orderedIds) !== count(array_unique($orderedIds))) {
            throw ValidationException::withMessages(['order' => __('f08.picks.duplicate_order')]);
        }

        return DB::transaction(function () use ($actor, $orderedIds, $expectedVersion) {
            $config = $this->lockConfig();
            if ($config->version !== $expectedVersion) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $filters = HomePriceFilter::query()->where('market', 'PS')->orderBy('sort_order')->orderBy('id')->get()->keyBy('id');
            $currentIds = $filters->keys()->map(fn ($id) => (int) $id)->sort()->values()->all();
            $submittedSorted = collect($orderedIds)->sort()->values()->all();
            if ($currentIds !== $submittedSorted) {
                throw new ConflictHttpException(__('catalog.stale_update'));
            }

            $before = $filters->keys()->values()->all();
            foreach ($orderedIds as $index => $id) {
                $item = $filters->get($id);
                if ($item && $item->sort_order !== $index + 1) {
                    $item->update(['sort_order' => $index + 1, 'updated_by' => $actor->id]);
                }
            }

            $newVersion = $this->bumpVersion($config, $actor);
            $this->audit($actor, 'price_filter.reordered', ['before' => $before, 'after' => $orderedIds]);

            return $newVersion;
        });
    }

    private function lockConfig(): HomeSectionConfig
    {
        $this->ensureDefaults();

        return HomeSectionConfig::query()->whereKey(self::SECTION_KEY)->lockForUpdate()->firstOrFail();
    }

    private function bumpVersion(HomeSectionConfig $config, User $actor): int
    {
        $next = $config->version + 1;
        $config->update(['version' => $next, 'updated_by' => $actor->id]);

        return $next;
    }

    private function cleanLabel(?string $label): ?string
    {
        $trimmed = trim((string) $label);

        return $trimmed === '' ? null : $trimmed;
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
